<?php

declare(strict_types=1);

namespace Wr\Core\Client;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Wr\Core\Sync\Entity;

/** Writes server rows straight into the device tables. */
final class Replica
{
    private const TIMESTAMPS = ['created_at', 'updated_at', 'deleted_at'];

    /** @var array<string, list<string>> */
    private array $columns = [];

    /** @param list<array{entity: string, record: array<string, mixed>}> $changes */
    public function apply(array $changes): void
    {
        $latest = [];

        foreach ($changes as $change) {
            $entity = Entity::tryFrom((string) ($change['entity'] ?? ''));

            if ($entity !== null && isset($change['record']['id'])) {
                $latest[$entity->value][$change['record']['id']] = $change['record'];
            }
        }

        foreach (Entity::cases() as $entity) {
            if (! isset($latest[$entity->value])) {
                continue;
            }

            $columns = $this->columns[$entity->value] ??= Schema::getColumnListing($entity->value);
            $rows = array_map(fn (array $record): array => $this->row($record, $columns), array_values($latest[$entity->value]));

            foreach (array_chunk($rows, 50) as $chunk) {
                DB::table($entity->value)->upsert($chunk, ['id'], array_values(array_diff($columns, ['id'])));
            }
        }
    }

    /** Removes all replicated data and pending work from this device. */
    public function wipe(): void
    {
        $this->transaction(function (): void {
            foreach (array_reverse(Entity::cases()) as $entity) {
                DB::table($entity->value)->delete();
            }

            foreach (['sync_outbox', 'sync_baselines', 'sync_issues'] as $table) {
                DB::table($table)->delete();
            }

            DB::table('client_state')->whereIn('key', ['cursor', 'scope', 'last_sync_at', 'sync_status'])->delete();
        });
    }

    public function transaction(callable $callback): mixed
    {
        return DB::transaction(function () use ($callback): mixed {
            if (DB::connection()->getDriverName() === 'sqlite') {
                DB::statement('PRAGMA defer_foreign_keys = ON');
            }

            return $callback();
        });
    }

    private function row(array $record, array $columns): array
    {
        $row = [];
        $timezone = config('app.timezone', 'UTC');

        foreach ($columns as $column) {
            $value = $record[$column] ?? null;

            if ($value !== null && in_array($column, self::TIMESTAMPS, true)) {
                $value = CarbonImmutable::parse($value)->setTimezone($timezone)->format('Y-m-d H:i:s');
            }

            $row[$column] = is_bool($value) ? (int) $value : $value;
        }

        return $row;
    }
}
