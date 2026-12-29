<?php

declare(strict_types=1);

namespace Wr\Core\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Wr\Core\Enums\Permission;

class RolePermission extends SyncModel
{
    protected $fillable = ['role_id', 'permission'];

    protected function casts(): array
    {
        return [...parent::casts(), 'permission' => Permission::class];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}
