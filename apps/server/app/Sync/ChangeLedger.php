<?php

declare(strict_types=1);

namespace App\Sync;

use App\Models\SyncChange;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LogicException;
use Wr\Core\Models\Project;
use Wr\Core\Sync\Entity;

/**
 * Serializes writes and records one versioned change per touched row.
 * Every write to synchronized tables must run inside record().
 */
final class ChangeLedger
{
    private ?array $touched = null;

    private ?string $userId = null;

    private ?string $mutationId = null;

    private ?string $primary = null;

    public function observe(): void
    {
        foreach (Entity::cases() as $entity) {
            $classes = [$entity->model(), ...($entity === Entity::Users ? [User::class] : [])];

            foreach ($classes as $class) {
                $class::created(fn (Model $model) => $this->track($entity, $model, 'created'));
                $class::updated(fn (Model $model) => $this->track($entity, $model, 'updated'));
                $class::deleted(fn (Model $model) => $this->track($entity, $model, 'deleted'));
            }

            if ($entity === Entity::Projects) {
                Project::creating(function (Project $project): void {
                    $this->assertRecording();
                    $project->item_number = (int) Project::withTrashed()->max('item_number') + 1;
                });
            }
        }
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function record(Closure $callback, ?string $userId = null, ?string $mutationId = null, ?string $primary = null): mixed
    {
        if ($this->touched !== null) {
            return $callback();
        }

        try {
            return DB::transaction(function () use ($callback, $userId, $mutationId, $primary): mixed {
                $this->lock();
                $this->touched = [];
                $this->userId = $userId;
                $this->mutationId = $mutationId;
                $this->primary = $primary;

                $result = $callback();
                $this->flush();

                return $result;
            });
        } finally {
            $this->touched = $this->userId = $this->mutationId = $this->primary = null;
        }
    }

    public function lock(): void
    {
        DB::table('sync_clock')->where('id', 1)->lockForUpdate()->first();
    }

    private function assertRecording(): void
    {
        if ($this->touched === null) {
            throw new LogicException('Synchronized writes must run inside ChangeLedger::record().');
        }
    }

    private function track(Entity $entity, Model $model, string $event): void
    {
        $this->assertRecording();

        $key = $entity->value.':'.$model->getKey();
        $entry = $this->touched[$key] ?? ['entity' => $entity, 'id' => $model->getKey(), 'action' => 'updated', 'fields' => [], 'parent' => null];

        if ($event === 'created') {
            $entry['action'] = 'created';
        } elseif ($event === 'deleted') {
            $entry['action'] = 'deleted';
        } else {
            foreach (array_keys($model->getChanges()) as $field) {
                if ($field === 'deleted_at') {
                    $entry['action'] = $model->deleted_at === null ? 'restored' : 'deleted';
                } elseif (! in_array($field, ['updated_at', 'version'], true)) {
                    $entry['fields'][$entity->conflictUnit($field)] = true;
                }
            }
        }

        if ($parent = $entity->parent()) {
            $entry['parent'] = [$parent, $model->getAttribute($entity->parentKey()), $entity->parentField()];
        }

        $this->touched[$key] = $entry;
    }

    private function flush(): void
    {
        foreach ($this->touched as $entry) {
            if ($entry['parent'] === null) {
                continue;
            }

            [$parent, $id, $field] = $entry['parent'];
            $key = $parent->value.':'.$id;
            $this->touched[$key] ??= ['entity' => $parent, 'id' => $id, 'action' => 'updated', 'fields' => [], 'parent' => null];
            $this->touched[$key]['fields'][$field] = true;
        }

        $cascaded = [];

        if ($this->primary !== null && ($this->touched[$this->primary]['action'] ?? null) === 'deleted') {
            foreach ($this->touched as $key => $entry) {
                if ($key !== $this->primary && $entry['action'] === 'deleted') {
                    $cascaded[] = ['entity' => $entry['entity']->value, 'id' => $entry['id']];
                }
            }
        }

        $now = now();

        foreach ($this->touched as $key => $entry) {
            $table = DB::table($entry['entity']->value)->where('id', $entry['id']);
            $version = (int) $table->value('version') + 1;
            $table->update(['version' => $version]);

            SyncChange::query()->create([
                'entity' => $entry['entity']->value,
                'record_id' => $entry['id'],
                'version' => $version,
                'action' => $entry['action'],
                'fields' => array_keys($entry['fields']),
                'cascaded' => $key === $this->primary && $cascaded ? $cascaded : null,
                'user_id' => $this->userId,
                'mutation_id' => $this->mutationId,
                'created_at' => $now,
            ]);
        }
    }
}
