<?php

declare(strict_types=1);

namespace Wr\Core\Tests;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Wr\Core\Actions\SaveCatalog;
use Wr\Core\Client\ClientState;
use Wr\Core\Client\SessionStore;
use Wr\Core\Database\Seeders\CoreSeeder;
use Wr\Core\Enums\DefaultRole;
use Wr\Core\Models\Role;
use Wr\Core\Models\User;
use Wr\Core\Sync\Entity;
use Wr\Core\Sync\RecordSerializer;

/** Minimal in-memory stand-in for the API, used by client tests. */
final class FakeServer
{
    /** @var list<array{entity: string, record: array}> */
    public array $changes = [];

    public array $pushed = [];

    public array $conflicts = [];

    public bool $offline = false;

    public bool $reset = false;

    public ?Closure $respond = null;

    public ?Closure $beforePull = null;

    public User $user;

    public int $refreshes = 0;

    public static function install(DefaultRole $role = DefaultRole::Admin): self
    {
        $server = new self;

        app(CoreSeeder::class)->run(app(SaveCatalog::class));
        $user = User::query()->create(['name' => 'Tester', 'email' => 'tester@wr.test', 'locale' => 'en']);
        $user->roleAssignments()->create(['role_id' => Role::query()->where('key', $role->value)->value('id')]);
        $server->user = $user;

        // Seeded rows stand in for data already pulled from the server.
        foreach (Entity::cases() as $entity) {
            DB::table($entity->value)->update(['version' => 1]);
        }

        app(ClientState::class)->put('api_url', 'https://wr.test');
        app(ClientState::class)->put('cursor', 1);
        app(SessionStore::class)->store($server->tokens());

        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $server->handle($request));

        return $server;
    }

    public function profile(): array
    {
        $policy = $this->user->accessPolicy();

        return [
            ...RecordSerializer::row($this->user->fresh()),
            'rank' => $policy->rank,
            'permissions' => array_map(fn ($p) => $p->value, $policy->permissions),
        ];
    }

    public function tokens(): array
    {
        return [
            'access_token' => 'access-'.Str::random(8),
            'access_expires_at' => now()->addHour()->toIso8601ZuluString(),
            'refresh_token' => 'refresh-'.Str::random(8),
            'refresh_expires_at' => now()->addDays(30)->toIso8601ZuluString(),
            'user' => $this->profile(),
        ];
    }

    public function change(Entity $entity, array $record): void
    {
        $this->changes[] = ['entity' => $entity->value, 'record' => $record];
    }

    private function handle(Request $request)
    {
        if ($this->offline) {
            throw new ConnectionException('offline');
        }

        $path = Str::after(parse_url($request->url(), PHP_URL_PATH), '/api/v1/');

        return match (true) {
            $path === 'auth/login' => Http::response($this->tokens()),
            $path === 'auth/refresh' => Http::response((++$this->refreshes) ? $this->tokens() : []),
            $path === 'auth/me' => Http::response(['data' => $this->profile()]),
            $path === 'auth/logout', $path === 'auth/password' => Http::response(null, 204),
            $path === 'sync/push' => Http::response(['results' => array_map($this->push(...), $request['mutations'])]),
            $path === 'sync/pull' => $this->pull($request),
            $path === 'sync/conflicts' => Http::response(['data' => array_values($this->conflicts)]),
            str_starts_with($path, 'sync/conflicts/') => $this->dismiss(Str::after($path, 'sync/conflicts/')),
            $path === 'users' => Http::response(['data' => [[...RecordSerializer::row($this->user), 'role_ids' => $this->user->roleAssignments()->pluck('role_id')->all()]], 'last_page' => 1]),
            $path === 'roles' => Http::response(['data' => Role::query()->with('permissions')->get()->map(fn (Role $role): array => [
                ...RecordSerializer::row($role),
                'permissions' => $role->permissions->map(fn ($p) => $p->permission->value)->all(),
            ])->all()]),
            default => Http::response(['message' => 'Not found'], 404),
        };
    }

    private function push(array $mutation): array
    {
        $this->pushed[] = $mutation;

        if ($this->respond !== null) {
            return ($this->respond)($mutation);
        }

        if ($mutation['resolves_conflict']) {
            unset($this->conflicts[$mutation['resolves_conflict']]);
        }

        $entity = Entity::from($mutation['entity']);
        $model = $entity->model()::withTrashed()->find($mutation['id']);
        $version = $mutation['base_version'] + 1;
        $record = $model ? [...RecordSerializer::row($model), 'version' => $version] : null;

        if ($record) {
            $this->change($entity, $record);
        }

        foreach (Entity::cases() as $child) {
            if ($child->parent() === $entity) {
                foreach ($child->model()::withTrashed()->where($child->parentKey(), $mutation['id'])->get() as $row) {
                    $this->change($child, [...RecordSerializer::row($row), 'version' => $version]);
                }
            }
        }

        return ['mutation_id' => $mutation['mutation_id'], 'entity' => $mutation['entity'], 'id' => $mutation['id'],
            'outcome' => 'applied', 'version' => $version, 'record' => $record, 'errors' => null, 'conflict' => null];
    }

    private function pull(Request $request)
    {
        if ($this->beforePull) {
            ($this->beforePull)();
            $this->beforePull = null;
        }

        $changes = $this->changes;
        $this->changes = [];
        $reset = $this->reset;
        $this->reset = false;

        return Http::response([
            'changes' => $changes,
            'cursor' => (int) $request['cursor'] + max(1, count($changes)),
            'has_more' => false,
            'scope' => str_repeat('a', 64),
            'reset' => $reset,
        ]);
    }

    private function dismiss(string $id)
    {
        unset($this->conflicts[$id]);

        return Http::response(null, 204);
    }
}
