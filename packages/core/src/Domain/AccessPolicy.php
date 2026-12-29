<?php

declare(strict_types=1);

namespace Wr\Core\Domain;

use Wr\Core\Enums\DefaultRole;
use Wr\Core\Enums\Permission;

final readonly class AccessPolicy
{
    /** @param list<Permission> $permissions */
    public function __construct(
        public int $rank,
        public array $permissions,
    ) {}

    public static function for(DefaultRole $role): self
    {
        return new self($role->rank(), $role->permissions());
    }

    public function allows(Permission $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->rank >= DefaultRole::SuperAdmin->rank() && $this->allows(Permission::AdminsManage);
    }

    /** Whether this actor may manage a user holding, or being given, the given rank. */
    public function canManageUser(int $targetRank): bool
    {
        if (! $this->allows(Permission::UsersManage)) {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        return $targetRank < $this->rank && $targetRank < DefaultRole::Admin->rank();
    }
}
