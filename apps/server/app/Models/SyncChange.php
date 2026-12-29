<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Wr\Core\Sync\Entity;

/** Change log that doubles as the audit trail. */
class SyncChange extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'entity' => Entity::class,
            'version' => 'integer',
            'fields' => 'array',
            'cascaded' => 'array',
        ];
    }
}
