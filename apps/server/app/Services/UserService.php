<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Sync\ChangeLedger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rules\Password;
use Wr\Core\Domain\AccessPolicy;
use Wr\Core\Enums\DefaultRole;
use Wr\Core\Enums\Permission;
use Wr\Core\Enums\RetirementOutcome;
use Wr\Core\Models\FollowUp;
use Wr\Core\Models\Role;
use Wr\Core\Sync\RecordSerializer;
use Wr\Core\Validation\UserRules;
use Wr\Core\Validation\Validate;

final readonly class UserService
{
    public function __construct(
        private ChangeLedger $ledger,
        private SessionService $sessions,
    ) {}

    public static function passwordRules(): array
    {
        return ['string', 'max:72', Password::min(10)->mixedCase()->numbers()];
    }

    public function save(User $actor, array $data, ?User $target = null): User
    {
        $saved = $this->ledger->record(function () use ($actor, $data, $target): User {
            $actorPolicy = $actor->refresh()->accessPolicy();
            $target?->refresh();

            if ($target) {
                $this->authorizeOver($actorPolicy, $this->rankOf($target));
                $data = ['role_ids' => $target->roleAssignments()->pluck('role_id')->all(), ...$data];
            } elseif (! $actorPolicy->allows(Permission::UsersManage)) {
                throw new AuthorizationException;
            }

            if (is_string($data['email'] ?? null)) {
                $data['email'] = mb_strtolower(trim($data['email']));
            }

            $password = $data['password'] ?? null;
            unset($data['password']);

            $valid = Validate::run($data, UserRules::rules($target), $target);
            $password = Validate::run(['password' => $password], [
                'password' => [$target ? 'nullable' : 'required', ...self::passwordRules()],
            ])['password'] ?? null;

            $roles = Role::query()->with('permissions')->whereKey($valid['role_ids'])->get();

            foreach ($roles as $role) {
                $this->authorizeRole($actorPolicy, $role);
            }

            $active = (bool) ($valid['is_active'] ?? true);
            $isSelf = $target?->id === $actor->id;

            if ($isSelf && ! $active) {
                Validate::fail('is_active', __('server.errors.self_account'));
            }

            if ($target && $this->isSuperAdmin($target)
                && (! $active || ! $roles->contains(fn (Role $role): bool => $role->key === DefaultRole::SuperAdmin->value))) {
                $this->assertAnotherSuperAdmin($target);
            }

            $user = $target ?? new User;
            $wasActive = $user->is_active;
            $user->fill(Arr::except($valid, ['role_ids']))->save();
            $this->syncRoles($user, $valid['role_ids']);

            if ($password !== null) {
                $this->sessions->setPassword($user, $password);
            }

            if ($target && (! $user->is_active && $wasActive || $password !== null)) {
                $this->sessions->revokeAll($user);
            }

            return $user;
        }, $actor->id);

        return $saved->refresh();
    }

    public function retire(User $actor, User $target): RetirementOutcome
    {
        return $this->ledger->record(function () use ($actor, $target): RetirementOutcome {
            $target->refresh();
            $this->authorizeOver($actor->refresh()->accessPolicy(), $this->rankOf($target));

            if ($target->id === $actor->id) {
                Validate::fail('id', __('server.errors.self_account'));
            }

            if ($this->isSuperAdmin($target)) {
                $this->assertAnotherSuperAdmin($target);
            }

            $this->sessions->revokeAll($target);

            if (FollowUp::query()->where('user_id', $target->id)->exists()) {
                $target->update(['is_active' => false]);

                return RetirementOutcome::Deactivated;
            }

            $target->credential()->delete();
            $target->roleAssignments()->get()->each->delete();
            $target->delete();

            return RetirementOutcome::Deleted;
        }, $actor->id);
    }

    public static function present(User $user): array
    {
        return [
            ...RecordSerializer::row($user),
            'role_ids' => $user->roleAssignments->pluck('role_id')->values()->all(),
        ];
    }

    private function authorizeOver(AccessPolicy $actor, int $rank): void
    {
        if (! $actor->canManageUser($rank)) {
            throw new AuthorizationException;
        }
    }

    private function authorizeRole(AccessPolicy $actor, Role $role): void
    {
        $this->authorizeOver($actor, $role->rank);

        if ($actor->isSuperAdmin()) {
            return;
        }

        foreach ($role->permissions as $grant) {
            if (! $actor->allows($grant->permission)) {
                throw new AuthorizationException;
            }
        }
    }

    /** Includes inactive roles so a deactivated admin stays protected. */
    private function rankOf(User $user): int
    {
        return (int) Role::query()->whereKey($user->roleAssignments()->pluck('role_id'))->max('rank');
    }

    private function isSuperAdmin(User $user): bool
    {
        return $user->roleAssignments()->whereHas('role', fn ($query) => $query->where('key', DefaultRole::SuperAdmin->value))->exists();
    }

    private function assertAnotherSuperAdmin(User $user): void
    {
        $exists = User::query()->where('is_active', true)->whereKeyNot($user->id)
            ->whereHas('roleAssignments.role', fn ($query) => $query->where('key', DefaultRole::SuperAdmin->value))
            ->exists();

        if (! $exists) {
            Validate::fail('role_ids', __('server.errors.last_super_admin'));
        }
    }

    private function syncRoles(User $user, array $roleIds): void
    {
        $wanted = array_flip($roleIds);

        foreach ($user->roleAssignments()->get() as $assignment) {
            if (isset($wanted[$assignment->role_id])) {
                unset($wanted[$assignment->role_id]);
            } else {
                $assignment->delete();
            }
        }

        foreach (array_keys($wanted) as $roleId) {
            $user->roleAssignments()->create(['role_id' => $roleId]);
        }

        $user->unsetRelation('roleAssignments');
    }
}
