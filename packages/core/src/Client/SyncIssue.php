<?php

declare(strict_types=1);

namespace Wr\Core\Client;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Wr\Core\Sync\ConflictReason;
use Wr\Core\Sync\Entity;
use Wr\Core\Sync\Operation;

/** A conflict waiting for a decision, or a change the server rejected. */
class SyncIssue extends Model
{
    public const CONFLICT = 'conflict';

    public const REJECTED = 'rejected';

    public const UPDATED_AT = null;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'entity' => Entity::class,
            'reason' => ConflictReason::class,
            'operation' => Operation::class,
            'fields' => 'array',
            'client_values' => 'array',
            'server_values' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function scopeConflicts(Builder $query): void
    {
        $query->where('kind', self::CONFLICT);
    }

    /** Whether the user may force their own version of this conflict. */
    public function canKeepMine(): bool
    {
        return $this->kind === self::CONFLICT && in_array($this->reason, [
            ConflictReason::SameField,
            ConflictReason::FinancialBlock,
            ConflictReason::EditedElsewhere,
            ConflictReason::DeletedElsewhere,
        ], true);
    }

    public static function fromConflict(array $payload): self
    {
        return self::query()->updateOrCreate(['id' => $payload['id']], [
            'mutation_id' => $payload['mutation_id'],
            'kind' => self::CONFLICT,
            'entity' => $payload['entity'],
            'record_id' => $payload['record_id'],
            'reason' => $payload['reason'],
            'message' => $payload['message'] ?? null,
            'operation' => $payload['client_values']['operation'],
            'fields' => $payload['fields'] ?? [],
            'client_values' => $payload['client_values']['values'] ?? [],
            'server_values' => $payload['server_values'] ?? [],
            'created_at' => $payload['created_at'] ?? now(),
        ]);
    }
}
