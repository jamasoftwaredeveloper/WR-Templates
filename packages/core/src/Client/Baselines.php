<?php

declare(strict_types=1);

namespace Wr\Core\Client;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Wr\Core\Sync\Entity;

/**
 * Remembers the server state of every row a local change touches,
 * so the change can be undone and pending work replayed after a sync.
 */
final class Baselines
{
    private bool $capturing = false;

    public function observe(): void
    {
        foreach (Entity::cases() as $entity) {
            if (! $entity->isWritable() && ! $entity->parent()?->isWritable()) {
                continue;
            }

            $class = $entity->model();
            $class::created(fn (Model $model) => $this->capture($entity, $model, true));
            $class::updating(fn (Model $model) => $this->capture($entity, $model));
            $class::deleting(fn (Model $model) => $this->capture($entity, $model));
        }
    }

    public function capture(Entity $entity, Model $model, bool $created = false): void
    {
        if (! $this->capturing) {
            return;
        }

        DB::table('sync_baselines')->insertOrIgnore([
            'entity' => $entity->value,
            'record_id' => $model->getKey(),
            'row' => $created ? null : json_encode($model->getRawOriginal(), JSON_THROW_ON_ERROR),
        ]);
    }

    /** Runs $callback recording the previous state of each row it writes. */
    public function record(callable $callback): mixed
    {
        $previous = $this->capturing;
        $this->capturing = true;

        try {
            return $callback();
        } finally {
            $this->capturing = $previous;
        }
    }

    /** Server version the local edits of a record are based on. */
    public function version(Entity $entity, string $id, int $fallback): int
    {
        $baseline = DB::table('sync_baselines')->where(['entity' => $entity->value, 'record_id' => $id])->first();

        if ($baseline === null) {
            return $fallback;
        }

        return $baseline->row === null ? 0 : (int) (json_decode($baseline->row, true)['version'] ?? 0);
    }

    /** Undoes every captured local change. Must run inside a transaction. */
    public function restore(): int
    {
        $baselines = DB::table('sync_baselines')->get()->sortByDesc(fn ($row) => Entity::from($row->entity)->order());

        foreach ($baselines as $baseline) {
            $query = DB::table($baseline->entity)->where('id', $baseline->record_id);

            if ($baseline->row === null) {
                $query->delete();

                continue;
            }

            $row = json_decode($baseline->row, true, 512, JSON_THROW_ON_ERROR);

            $query->exists() ? $query->update($row) : DB::table($baseline->entity)->insert($row);
        }

        DB::table('sync_baselines')->delete();

        return $baselines->count();
    }
}
