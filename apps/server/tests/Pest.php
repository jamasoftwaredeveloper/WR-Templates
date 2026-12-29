<?php

use App\Models\User;
use App\Services\SessionService;
use App\Sync\ChangeLedger;
use Illuminate\Support\Str;
use Tests\TestCase;
use Wr\Core\Enums\DefaultRole;
use Wr\Core\Enums\StatusScope;
use Wr\Core\Models\Role;
use Wr\Core\Models\Status;

pest()->extend(TestCase::class)->in('Feature');

const TEST_PASSWORD = 'Secret12345';

function account(DefaultRole|Role $role = DefaultRole::Standard, array $attributes = []): User
{
    $role = $role instanceof Role ? $role : Role::query()->where('key', $role->value)->firstOrFail();

    return app(ChangeLedger::class)->record(function () use ($role, $attributes): User {
        $user = User::query()->create([
            'name' => 'User '.$role->key,
            'email' => Str::uuid().'@example.test',
            'locale' => 'en',
            ...$attributes,
        ]);
        $user->roleAssignments()->create(['role_id' => $role->id]);
        app(SessionService::class)->setPassword($user, TEST_PASSWORD);

        return $user;
    });
}

function tokenFor(User $user): string
{
    return $user->createToken('test', ['*'], now()->addHour())->plainTextToken;
}

function status(StatusScope $scope, string $name): Status
{
    return Status::query()->within($scope)->where('name', $name)->firstOrFail();
}

function mutation(string $entity, string $operation, ?string $id = null, array $values = [], int $base = 0, array $extra = []): array
{
    return [
        'mutation_id' => (string) Str::uuid7(),
        'entity' => $entity,
        'id' => $id ?? (string) Str::uuid7(),
        'operation' => $operation,
        'base_version' => $base,
        'values' => $values,
        ...$extra,
    ];
}

function push(string $token, array ...$mutations): array
{
    return test()->api($token, 'POST', 'sync/push', ['mutations' => $mutations])->assertOk()->json('results');
}
