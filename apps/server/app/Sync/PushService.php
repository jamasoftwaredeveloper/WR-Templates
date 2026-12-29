<?php

declare(strict_types=1);

namespace App\Sync;

use App\Models\SyncChange;
use App\Models\SyncConflict;
use App\Models\SyncMutation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Wr\Core\Domain\AccessPolicy;
use Wr\Core\Domain\DomainRuleException;
use Wr\Core\Enums\StatusEffect;
use Wr\Core\Models\Invoice;
use Wr\Core\Models\Payment;
use Wr\Core\Models\SyncModel;
use Wr\Core\Sync\ConflictReason;
use Wr\Core\Sync\Entity;
use Wr\Core\Sync\Mutation;
use Wr\Core\Sync\Operation;
use Wr\Core\Sync\Outcome;
use Wr\Core\Sync\RecordSerializer;

/** Applies device mutations one by one, each in its own transaction. */
final readonly class PushService
{
    private const DELETED_UNIT = '_deleted';

    public function __construct(
        private ChangeLedger $ledger,
        private RecordWriter $writer,
        private Merger $merger,
        private DuplicateFinder $duplicates,
    ) {}

    /** @param list<Mutation> $mutations */
    public function handle(User $user, array $mutations): array
    {
        $results = [];
        // Versions this batch produced, so later offline edits of the same record build on them.
        $rebased = [];

        foreach (Mutation::ordered($mutations) as $mutation) {
            $target = $mutation->target();
            $effective = $mutation;

            if (($rebased[$target]['base'] ?? null) === $mutation->baseVersion) {
                $effective = $mutation->withBaseVersion($rebased[$target]['version']);
            }

            $result = $this->process($user, $mutation, $effective);
            $results[] = $result;

            if (Outcome::from($result['outcome'])->succeeded()) {
                $rebased[$target] = ['base' => $mutation->baseVersion, 'version' => $result['version']];
            } else {
                unset($rebased[$target]);
            }
        }

        return $results;
    }

    private function process(User $user, Mutation $original, Mutation $mutation): array
    {
        $fingerprint = hash('sha256', json_encode($original->toArray(), JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($user, $original, $mutation, $fingerprint): array {
            $this->ledger->lock();

            if ($previous = SyncMutation::query()->find($original->mutationId)) {
                if ($previous->user_id !== $user->id || $previous->fingerprint !== $fingerprint
                    || ! $this->allowed($user->accessPolicy(), $original)) {
                    return $this->rejected($original, 'mutation_id', __('server.errors.mutation_reused'));
                }

                return $previous->result;
            }

            $result = $this->apply($user, $mutation);

            SyncMutation::query()->create([
                'id' => $original->mutationId,
                'user_id' => $user->id,
                'entity' => $original->entity->value,
                'record_id' => $original->id,
                'fingerprint' => $fingerprint,
                'outcome' => $result['outcome'],
                'result' => $result,
            ]);

            return $result;
        });
    }

    private function apply(User $user, Mutation $mutation): array
    {
        $entity = $mutation->entity;
        // Policies are read again under the lock so revoked access applies immediately.
        $policy = $user->refresh()->accessPolicy();

        if (! $user->is_active || ! $this->allowed($policy, $mutation)) {
            return $this->rejected($mutation, 'entity', __('server.errors.forbidden'));
        }

        $conflict = $mutation->resolvesConflict ? $this->openConflict($user, $mutation) : null;

        if ($mutation->resolvesConflict && $conflict === null) {
            return $this->rejected($mutation, 'resolves_conflict', __('server.errors.unknown_conflict'));
        }

        if ($unknown = array_diff(array_keys($mutation->values), $entity->writableFields())) {
            return $this->rejected($mutation, 'values', __('server.errors.unknown_fields', ['fields' => implode(', ', $unknown)]));
        }

        /** @var SyncModel|null $record */
        $record = $entity->model()::withTrashed()->find($mutation->id);

        if ($mutation->operation === Operation::Create ? $record !== null : $record === null) {
            $key = $record ? 'already_exists' : 'not_found';

            return $this->rejected($mutation, 'id', __('server.errors.'.$key));
        }

        if ($record && $mutation->baseVersion > $record->version) {
            return $this->rejected($mutation, 'base_version', __('server.errors.invalid_version'), $record);
        }

        try {
            $result = match ($mutation->operation) {
                Operation::Create => $this->create($user, $mutation),
                Operation::Update => $this->update($user, $mutation, $record),
                Operation::Delete => $this->delete($user, $mutation, $record),
                Operation::Restore => $this->restore($user, $mutation, $record, $conflict),
            };
        } catch (ValidationException $exception) {
            $record = $record?->fresh();

            return $this->fromValidation($user, $mutation, $record, $exception->errors());
        } catch (DomainRuleException $exception) {
            return $this->result($mutation, Outcome::Rejected, $record?->fresh(), ['entity' => [$exception->translated()]]);
        }

        if ($conflict && Outcome::from($result['outcome'])->succeeded()) {
            $conflict->update(['resolved_at' => now()]);
        }

        return $result;
    }

    private function allowed(AccessPolicy $policy, Mutation $mutation): bool
    {
        return $mutation->entity->isWritable() && $policy->allows($mutation->entity->permissionFor($mutation->operation));
    }

    private function create(User $user, Mutation $mutation): array
    {
        if ($mutation->entity === Entity::Payments && ($invoice = $this->overpaidInvoice($mutation))) {
            return $this->conflict($user, $mutation, ConflictReason::Overpayment, ['amount'], null, $invoice);
        }

        $this->write($user, $mutation, fn () => $this->writer->write($mutation->entity, $mutation->id, $mutation->values, $user));

        return $this->result($mutation, Outcome::Applied, $this->load($mutation));
    }

    private function update(User $user, Mutation $mutation, SyncModel $record): array
    {
        if ($record->trashed()) {
            return $this->conflict($user, $mutation, ConflictReason::DeletedElsewhere, [self::DELETED_UNIT], $record);
        }

        $stale = $mutation->baseVersion < $record->version;
        $values = $mutation->values;

        if ($stale) {
            $merged = $this->merger->merge(
                $mutation->entity,
                RecordSerializer::aggregate($mutation->entity, $record),
                $values,
                $this->changedSince($mutation),
            );

            if ($merged['conflicts']) {
                $reason = in_array(Entity::FINANCIAL_BLOCK, $merged['conflicts'], true)
                    ? ConflictReason::FinancialBlock
                    : ConflictReason::SameField;

                return $this->conflict($user, $mutation, $reason, $merged['conflicts'], $record);
            }

            $values = $merged['values'];
        }

        if ($values !== []) {
            $this->write($user, $mutation, fn () => $this->writer->write($mutation->entity, $mutation->id, $values, $user, $record));
        }

        return $this->result($mutation, $stale ? Outcome::Merged : Outcome::Applied, $this->load($mutation));
    }

    private function delete(User $user, Mutation $mutation, SyncModel $record): array
    {
        if ($record->trashed()) {
            return $this->result($mutation, Outcome::Applied, $record);
        }

        if ($mutation->baseVersion < $record->version) {
            return $this->conflict($user, $mutation, ConflictReason::EditedElsewhere, [self::DELETED_UNIT], $record);
        }

        $this->write($user, $mutation, fn () => $this->writer->remove($record));

        return $this->result($mutation, Outcome::Applied, $this->load($mutation));
    }

    private function restore(User $user, Mutation $mutation, SyncModel $record, ?SyncConflict $conflict): array
    {
        if ($conflict?->reason !== ConflictReason::DeletedElsewhere || ! $record->trashed()) {
            return $this->rejected($mutation, 'operation', __('server.errors.cannot_restore'), $record);
        }

        $this->write($user, $mutation, function () use ($user, $mutation, $record): void {
            $deletion = SyncChange::query()
                ->where(['entity' => $mutation->entity->value, 'record_id' => $mutation->id, 'action' => 'deleted'])
                ->latest('version')
                ->first();

            $record->restore();

            foreach ($deletion?->cascaded ?? [] as $child) {
                Entity::from($child['entity'])->model()::onlyTrashed()->find($child['id'])?->restore();
            }

            $fresh = $mutation->entity->model()::query()->findOrFail($mutation->id);
            $values = [...RecordSerializer::aggregate($mutation->entity, $fresh), ...$mutation->values];

            if ($fresh instanceof Payment) {
                unset($values['invoice_id']);
            }

            $this->writer->write($mutation->entity, $mutation->id, $values, $user, $fresh);
        });

        return $this->result($mutation, Outcome::Applied, $this->load($mutation));
    }

    private function write(User $user, Mutation $mutation, callable $callback): void
    {
        $this->ledger->record($callback(...), $user->id, $mutation->mutationId, $mutation->target());
    }

    /** @return list<string> */
    private function changedSince(Mutation $mutation): array
    {
        $changes = SyncChange::query()
            ->where(['entity' => $mutation->entity->value, 'record_id' => $mutation->id])
            ->where('version', '>', $mutation->baseVersion)
            ->orderBy('version')
            ->get();

        $units = [];

        foreach ($changes as $change) {
            if ($change->action !== 'updated') {
                $units[] = self::DELETED_UNIT;

                foreach ($mutation->entity->writableFields() as $field) {
                    $units[] = $mutation->entity->conflictUnit($field);
                }
            }

            array_push($units, ...$change->fields);
        }

        return array_values(array_unique($units));
    }

    private function overpaidInvoice(Mutation $mutation): ?Invoice
    {
        $invoiceId = $mutation->values['invoice_id'] ?? null;
        $amount = $mutation->values['amount'] ?? null;

        if (! is_string($invoiceId) || ! is_numeric($amount)) {
            return null;
        }

        $invoice = Invoice::query()->with('paymentStatus')->find($invoiceId);

        if ($invoice === null || $invoice->paymentStatus->effect === StatusEffect::Canceled) {
            return null;
        }

        $paid = (int) $invoice->payments()->sum('amount');

        return $paid > 0 && ($invoice->paymentStatus->effect === StatusEffect::Paid || $paid + (int) $amount > $invoice->total)
            ? $invoice
            : null;
    }

    private function fromValidation(User $user, Mutation $mutation, ?SyncModel $record, array $errors): array
    {
        $duplicate = $this->duplicates->find($mutation->entity, $mutation->id, $mutation->values);

        if ($duplicate && array_keys($errors) === [$duplicate['field']]) {
            return $this->conflict($user, $mutation, ConflictReason::Duplicate, [$duplicate['field']], $record, $duplicate['record']);
        }

        return $this->result($mutation, Outcome::Rejected, $record, $errors);
    }

    private function conflict(User $user, Mutation $mutation, ConflictReason $reason, array $fields, ?SyncModel $record, ?SyncModel $other = null): array
    {
        $counterpart = $other ?? $record;
        $entity = Entity::from($counterpart->getTable());

        $conflict = SyncConflict::query()->create([
            'user_id' => $user->id,
            'mutation_id' => $mutation->mutationId,
            'entity' => $mutation->entity->value,
            'record_id' => $mutation->id,
            'reason' => $reason->value,
            'fields' => $fields,
            'client_values' => ['operation' => $mutation->operation->value, 'values' => $mutation->values],
            'server_values' => [
                'entity' => $entity->value,
                'record' => RecordSerializer::row($counterpart),
                'values' => $counterpart->trashed() ? null : RecordSerializer::aggregate($entity, $counterpart),
            ],
        ]);

        return [...$this->result($mutation, Outcome::Conflict, $record), 'conflict' => $conflict->toPayload()];
    }

    private function openConflict(User $user, Mutation $mutation): ?SyncConflict
    {
        return SyncConflict::query()
            ->whereKey($mutation->resolvesConflict)
            ->where(['user_id' => $user->id, 'entity' => $mutation->entity->value, 'record_id' => $mutation->id])
            ->whereNull('resolved_at')
            ->first();
    }

    private function load(Mutation $mutation): SyncModel
    {
        return $mutation->entity->model()::withTrashed()->findOrFail($mutation->id);
    }

    private function rejected(Mutation $mutation, string $field, string $message, ?SyncModel $record = null): array
    {
        return $this->result($mutation, Outcome::Rejected, $record, [$field => [$message]]);
    }

    private function result(Mutation $mutation, Outcome $outcome, ?SyncModel $record, array $errors = []): array
    {
        return [
            'mutation_id' => $mutation->mutationId,
            'entity' => $mutation->entity->value,
            'id' => $mutation->id,
            'outcome' => $outcome->value,
            'version' => $record?->version,
            'record' => $record ? RecordSerializer::row($record) : null,
            'errors' => $errors ?: null,
            'conflict' => null,
        ];
    }
}
