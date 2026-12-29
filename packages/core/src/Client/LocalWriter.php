<?php

declare(strict_types=1);

namespace Wr\Core\Client;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Wr\Core\Actions\DeleteRecord;
use Wr\Core\Actions\RecordPayment;
use Wr\Core\Actions\RetireCatalog;
use Wr\Core\Actions\SaveCatalog;
use Wr\Core\Actions\SaveInvoice;
use Wr\Core\Actions\SaveRecord;
use Wr\Core\Enums\RetirementOutcome;
use Wr\Core\Enums\StatusEffect;
use Wr\Core\Models\CatalogModel;
use Wr\Core\Models\Invoice;
use Wr\Core\Models\Status;
use Wr\Core\Models\SyncModel;
use Wr\Core\Sync\Entity;
use Wr\Core\Sync\Mutation;
use Wr\Core\Sync\Operation;
use Wr\Core\Sync\RecordSerializer;

/** Saves changes on the device and queues them for the server in the same transaction. */
final readonly class LocalWriter
{
    public function __construct(
        private SessionStore $session,
        private Baselines $baselines,
        private ClientState $state,
        private SaveCatalog $catalogs,
        private SaveRecord $records,
        private SaveInvoice $invoices,
        private RecordPayment $payments,
        private RetireCatalog $retire,
        private DeleteRecord $delete,
    ) {}

    /** Creates a record, or updates the one identified by $id when $create is false. */
    public function save(Entity $entity, array $data, ?string $id = null, ?string $resolves = null, ?int $base = null): SyncModel
    {
        $operation = $id === null ? Operation::Create : Operation::Update;
        $this->authorize($entity, $operation);

        return DB::transaction(function () use ($entity, $data, $id, $operation, $resolves, $base): SyncModel {
            $current = $id === null ? null : $this->find($entity, $id);
            $before = $current ? RecordSerializer::aggregate($entity, $current) : [];
            $version = $base ?? ($current ? $this->baselines->version($entity, $id, $current->version) : 0);
            $id ??= (string) Str::uuid7();

            $model = $this->baselines->record(fn (): SyncModel => $this->write($entity, $id, Arr::only($data, $entity->writableFields()), $current));
            $model = $entity->model()::query()->findOrFail($model->getKey());
            $after = RecordSerializer::aggregate($entity, $model);

            if ($operation === Operation::Create) {
                $this->queue($entity, $id, $operation, 0, $after, [], $resolves);
            } else {
                $changes = $this->changes($entity, $before, $after);

                if ($changes !== [] || $resolves !== null) {
                    $this->queue($entity, $id, $operation, $version, $changes, Arr::only($before, array_keys($changes)), $resolves);
                }
            }

            $this->state->touch();

            return $model;
        });
    }

    public function remove(Entity $entity, string $id, ?string $resolves = null, ?int $base = null): RetirementOutcome
    {
        $this->authorize($entity, Operation::Delete);

        return DB::transaction(function () use ($entity, $id, $resolves, $base): RetirementOutcome {
            $current = $this->find($entity, $id);
            $before = RecordSerializer::aggregate($entity, $current);
            $version = $base ?? $this->baselines->version($entity, $id, $current->version);

            $outcome = $this->baselines->record(fn (): RetirementOutcome => $this->erase($current));

            $this->queue($entity, $id, Operation::Delete, $version, [], $before, $resolves, $outcome);
            $this->state->touch();

            return $outcome;
        });
    }

    public function restore(Entity $entity, string $id, array $values, string $resolves, int $base): SyncModel
    {
        $this->authorize($entity, Operation::Restore);

        return DB::transaction(function () use ($entity, $id, $values, $resolves, $base): SyncModel {
            $values = Arr::only($values, $entity->writableFields());
            $model = $this->baselines->record(fn (): SyncModel => $this->revive($entity, $id, $values));

            $this->queue($entity, $id, Operation::Restore, $base, $values, [], $resolves);
            $this->state->touch();

            return $model;
        });
    }

    /** Reapplies a pending mutation on top of freshly pulled server data. */
    public function replay(Mutation $mutation): void
    {
        $this->baselines->record(function () use ($mutation): void {
            /** @var Entity $entity */
            $entity = $mutation->entity;

            match ($mutation->operation) {
                Operation::Create => $this->write($entity, $mutation->id, $mutation->values, null),
                Operation::Update => $this->write($entity, $mutation->id, $mutation->values, $this->find($entity, $mutation->id)),
                Operation::Delete => $this->erase($this->find($entity, $mutation->id)),
                Operation::Restore => $this->revive($entity, $mutation->id, $mutation->values),
            };
        });
    }

    public function authorize(Entity $entity, Operation $operation): void
    {
        if (! $entity->isWritable() || ! $this->session->allows($entity->permissionFor($operation))) {
            throw new AuthorizationException(__('wr::client.forbidden'));
        }
    }

    private function find(Entity $entity, string $id): SyncModel
    {
        return $entity->model()::query()->findOrFail($id);
    }

    private function write(Entity $entity, string $id, array $values, ?SyncModel $current): SyncModel
    {
        $target = $current ?? $entity->model();

        return match ($entity) {
            Entity::Invoices => $this->invoices->handle($this->invoiceValues($values, $current), $current, $id),
            Entity::Payments => $this->payments->handle($values, $current, $id),
            Entity::BuildingAliases => $this->catalogs->alias($values, $current, $id),
            Entity::FollowUps => $this->records->handle(
                $target,
                $current ? $values : [...$values, 'user_id' => $this->followUpAuthor()],
                $id,
            ),
            default => is_a($entity->model(), CatalogModel::class, true)
                ? $this->catalogs->handle($target, $values, $id)
                : $this->records->handle($target, $values, $id),
        };
    }

    /** Mirrors the server: a replayed Paid status that precedes its payment is left to the payment. */
    private function invoiceValues(array $values, ?Invoice $current): array
    {
        $before = $values['status_before_paid_id'] ?? null;
        unset($values['status_before_paid_id']);

        if ($before !== null && ($current === null || $current->payment_status_id !== ($values['payment_status_id'] ?? null))) {
            $status = Status::query()->find($values['payment_status_id'] ?? '');

            if ($status?->effect === StatusEffect::Paid) {
                $values['payment_status_id'] = $before;
            }
        }

        return $values;
    }

    private function followUpAuthor(): ?string
    {
        $userId = $this->session->userId();

        return $userId && DB::table('users')->where(['id' => $userId, 'is_active' => true])->whereNull('deleted_at')->exists()
            ? $userId
            : null;
    }

    private function erase(SyncModel $model): RetirementOutcome
    {
        if ($model instanceof CatalogModel) {
            return $this->retire->handle($model);
        }

        $this->delete->handle($model);

        return RetirementOutcome::Deleted;
    }

    private function revive(Entity $entity, string $id, array $values): SyncModel
    {
        $model = $entity->model()::onlyTrashed()->findOrFail($id);
        $model->restore();
        $fresh = $this->find($entity, $id);

        return $this->write($entity, $id, $values, $fresh);
    }

    private function changes(Entity $entity, array $before, array $after): array
    {
        $changes = [];

        foreach ($after as $field => $value) {
            if ($value !== ($before[$field] ?? null)) {
                $changes[$field] = $value;
            }
        }

        // The settlement pair travels together so the server can rebuild it from the payments.
        if ($entity === Entity::Invoices && (array_key_exists('payment_status_id', $changes) || array_key_exists('status_before_paid_id', $changes))) {
            $changes['payment_status_id'] = $after['payment_status_id'];
            $changes['status_before_paid_id'] = $after['status_before_paid_id'];
        }

        return $changes;
    }

    private function queue(
        Entity $entity,
        string $id,
        Operation $operation,
        int $base,
        array $values,
        array $previous,
        ?string $resolves,
        ?RetirementOutcome $outcome = null,
    ): void {
        $pending = OutboxEntry::query()->where(['entity' => $entity->value, 'record_id' => $id])->orderByDesc('id')->first();

        if ($pending && ! $pending->sent && $pending->resolves_conflict === null && $resolves === null
            && $pending->operation !== Operation::Restore && $pending->operation !== Operation::Delete) {
            $this->fold($pending, $entity, $id, $operation, $values, $previous, $outcome);

            return;
        }

        OutboxEntry::query()->create([
            'mutation_id' => (string) Str::uuid7(),
            'entity' => $entity->value,
            'record_id' => $id,
            'operation' => $operation->value,
            'base_version' => $base,
            'values' => $values,
            'previous' => $previous,
            'resolves_conflict' => $resolves,
        ]);
    }

    /** Combines a new change into the unsent change of the same record. */
    private function fold(OutboxEntry $pending, Entity $entity, string $id, Operation $operation, array $values, array $previous, ?RetirementOutcome $outcome): void
    {
        if ($operation === Operation::Delete && $outcome === RetirementOutcome::Deactivated) {
            $operation = Operation::Update;
            $values = ['is_active' => false];
            $previous = ['is_active' => $previous['is_active'] ?? true];
        }

        $isCreate = $pending->operation === Operation::Create;

        if ($operation === Operation::Delete) {
            if ($isCreate && ! $this->hasEarlier($pending)) {
                $this->dropCreation($pending);

                return;
            }

            if (! $isCreate) {
                $pending->update(['operation' => Operation::Delete->value, 'values' => [], 'previous' => $pending->previous]);

                return;
            }
        }

        if ($operation === Operation::Update) {
            $pending->update($isCreate
                ? ['values' => $this->creationValues($entity, $id)]
                : ['values' => [...$pending->values, ...$values], 'previous' => [...$previous, ...($pending->previous ?? [])]]);

            return;
        }

        OutboxEntry::query()->create([
            'mutation_id' => (string) Str::uuid7(),
            'entity' => $entity->value,
            'record_id' => $id,
            'operation' => $operation->value,
            'base_version' => $pending->base_version,
            'values' => $values,
            'previous' => $previous,
        ]);
    }

    private function creationValues(Entity $entity, string $id): array
    {
        $values = RecordSerializer::aggregate($entity, $this->find($entity, $id));

        // Paid comes from the payments queued after this creation.
        if ($entity === Entity::Invoices && $values['status_before_paid_id'] !== null) {
            $values['payment_status_id'] = $values['status_before_paid_id'];
            $values['status_before_paid_id'] = null;
        }

        return $values;
    }

    private function hasEarlier(OutboxEntry $pending): bool
    {
        return OutboxEntry::query()
            ->where(['entity' => $pending->entity->value, 'record_id' => $pending->record_id])
            ->where('id', '<', $pending->id)
            ->exists();
    }

    /** Forgets a record that was created and removed before it ever reached the server. */
    private function dropCreation(OutboxEntry $pending): void
    {
        $children = match ($pending->entity) {
            Entity::Invoices => [Entity::Costs, Entity::Payments, Entity::ExemptionCertificates, Entity::FollowUps],
            Entity::Projects => [Entity::FollowUps],
            Entity::Buildings => [Entity::BuildingAliases],
            default => [],
        };

        $foreignKey = match ($pending->entity) {
            Entity::Invoices => 'invoice_id',
            Entity::Projects => 'project_id',
            default => 'building_id',
        };

        foreach ($children as $child) {
            $childIds = $child->model()::onlyTrashed()->where($foreignKey, $pending->record_id)->pluck('id');

            OutboxEntry::query()
                ->where(['entity' => $child->value, 'operation' => Operation::Create->value, 'sent' => false])
                ->whereIn('record_id', $childIds)
                ->delete();
        }

        $pending->delete();
    }
}
