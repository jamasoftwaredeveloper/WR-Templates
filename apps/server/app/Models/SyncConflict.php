<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Wr\Core\Sync\ConflictReason;
use Wr\Core\Sync\Entity;

class SyncConflict extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'entity' => Entity::class,
            'reason' => ConflictReason::class,
            'fields' => 'array',
            'client_values' => 'array',
            'server_values' => 'array',
            'resolved_at' => 'immutable_datetime',
        ];
    }

    public function toPayload(): array
    {
        return [
            'id' => $this->id,
            'mutation_id' => $this->mutation_id,
            'entity' => $this->entity->value,
            'record_id' => $this->record_id,
            'reason' => $this->reason->value,
            'message' => __('server.conflicts.'.$this->reason->value),
            'fields' => $this->fields,
            'client_values' => $this->client_values,
            'server_values' => $this->server_values,
            'created_at' => $this->created_at->toIso8601ZuluString(),
        ];
    }
}
