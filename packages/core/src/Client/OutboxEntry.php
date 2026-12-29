<?php

declare(strict_types=1);

namespace Wr\Core\Client;

use Illuminate\Database\Eloquent\Model;
use Wr\Core\Sync\Entity;
use Wr\Core\Sync\Mutation;
use Wr\Core\Sync\Operation;

class OutboxEntry extends Model
{
    protected $table = 'sync_outbox';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'entity' => Entity::class,
            'operation' => Operation::class,
            'base_version' => 'integer',
            'values' => 'array',
            'previous' => 'array',
            'sent' => 'boolean',
        ];
    }

    public function toMutation(): Mutation
    {
        return new Mutation(
            mutationId: $this->mutation_id,
            entity: $this->entity,
            id: $this->record_id,
            operation: $this->operation,
            baseVersion: $this->base_version,
            values: $this->values,
            resolvesConflict: $this->resolves_conflict,
        );
    }
}
