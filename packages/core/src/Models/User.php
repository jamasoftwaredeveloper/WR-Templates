<?php

declare(strict_types=1);

namespace Wr\Core\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Wr\Core\Domain\AccessPolicy;
use Wr\Core\Enums\Permission;

class User extends Authenticatable
{
    use HasUuids;
    use SoftDeletes;

    protected $table = 'users';

    protected $fillable = ['name', 'email', 'locale', 'is_active'];

    protected $attributes = [
        'version' => 0,
        'is_active' => true,
        'locale' => 'es',
    ];

    protected function casts(): array
    {
        return ['version' => 'integer', 'is_active' => 'boolean'];
    }

    public function roleAssignments(): HasMany
    {
        return $this->hasMany(RoleUser::class);
    }

    public function accessPolicy(): AccessPolicy
    {
        $assignments = $this->roleAssignments()->with('role.permissions')->get();
        $rank = 0;
        $permissions = [];

        foreach ($assignments as $assignment) {
            $role = $assignment->role;

            if (! $role?->is_active) {
                continue;
            }

            $rank = max($rank, $role->rank);

            foreach ($role->permissions as $grant) {
                $permissions[$grant->permission->value] = $grant->permission;
            }
        }

        return new AccessPolicy($rank, array_values($permissions));
    }

    public function hasPermission(Permission $permission): bool
    {
        return $this->is_active && $this->accessPolicy()->allows($permission);
    }
}
