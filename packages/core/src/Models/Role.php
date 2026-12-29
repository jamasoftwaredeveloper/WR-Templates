<?php

declare(strict_types=1);

namespace Wr\Core\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends CatalogModel
{
    protected $fillable = ['name', 'key', 'rank', 'is_active'];

    protected function casts(): array
    {
        return [...parent::casts(), 'rank' => 'integer', 'is_system' => 'boolean'];
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(RolePermission::class);
    }

    public function usageReferences(): array
    {
        return [RoleUser::class => 'role_id'];
    }
}
