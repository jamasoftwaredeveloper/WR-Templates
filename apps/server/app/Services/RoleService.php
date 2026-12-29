<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Sync\ChangeLedger;
use Illuminate\Auth\Access\AuthorizationException;
use Wr\Core\Actions\RetireCatalog;
use Wr\Core\Actions\SaveCatalog;
use Wr\Core\Domain\AccessPolicy;
use Wr\Core\Enums\Permission;
use Wr\Core\Enums\RetirementOutcome;
use Wr\Core\Models\Role;
use Wr\Core\Models\RolePermission;
use Wr\Core\Sync\RecordSerializer;
use Wr\Core\Validation\Validate;

final readonly class RoleService
{
    public function __construct(
        private ChangeLedger $ledger,
        private SaveCatalog $save,
        private RetireCatalog $retire,
    ) {}

    public function save(User $actor, array $data, ?Role $role = null): Role
    {
        return $this->ledger->record(function () use ($actor, $data, $role): Role {
            $policy = $this->policy($actor);

            if ($role) {
                $this->guard($policy, $role->refresh());
            }

            if (! $policy->isSuperAdmin()) {
                if (is_numeric($data['rank'] ?? null) && (int) $data['rank'] >= $policy->rank) {
                    throw new AuthorizationException;
                }

                foreach (is_array($data['permissions'] ?? null) ? $data['permissions'] : [] as $permission) {
                    $permission = is_string($permission) ? Permission::tryFrom($permission) : null;

                    if ($permission && ! $policy->allows($permission)) {
                        throw new AuthorizationException;
                    }
                }
            }

            if (is_array($data['permissions'] ?? null) && in_array(Permission::AdminsManage->value, $data['permissions'], true)) {
                Validate::fail('permissions', __('server.errors.reserved_permission'));
            }

            return $this->save->handle($role ?? Role::class, $data);
        }, $actor->id);
    }

    public function retire(User $actor, Role $role): RetirementOutcome
    {
        return $this->ledger->record(function () use ($actor, $role): RetirementOutcome {
            $this->guard($this->policy($actor), $role->refresh());

            return $this->retire->handle($role);
        }, $actor->id);
    }

    public static function present(Role $role): array
    {
        return [
            ...RecordSerializer::row($role),
            'permissions' => $role->permissions->map(fn (RolePermission $grant): string => $grant->permission->value)->values()->all(),
        ];
    }

    private function policy(User $actor): AccessPolicy
    {
        $policy = $actor->refresh()->accessPolicy();

        return $policy->allows(Permission::RolesManage) ? $policy : throw new AuthorizationException;
    }

    private function guard(AccessPolicy $policy, Role $role): void
    {
        if (! $policy->isSuperAdmin() && $role->rank >= $policy->rank) {
            throw new AuthorizationException;
        }
    }
}
