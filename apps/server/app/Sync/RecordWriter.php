<?php

declare(strict_types=1);

namespace App\Sync;

use App\Models\User;
use Wr\Core\Actions\DeleteRecord;
use Wr\Core\Actions\RecordPayment;
use Wr\Core\Actions\RetireCatalog;
use Wr\Core\Actions\SaveCatalog;
use Wr\Core\Actions\SaveInvoice;
use Wr\Core\Actions\SaveRecord;
use Wr\Core\Enums\StatusEffect;
use Wr\Core\Enums\StatusScope;
use Wr\Core\Models\CatalogModel;
use Wr\Core\Models\FollowUp;
use Wr\Core\Models\Invoice;
use Wr\Core\Models\Payment;
use Wr\Core\Models\Status;
use Wr\Core\Models\SyncModel;
use Wr\Core\Sync\Entity;
use Wr\Core\Validation\Validate;

/** Routes mutations to the shared domain actions. */
final readonly class RecordWriter
{
    public function __construct(
        private SaveCatalog $catalogs,
        private SaveRecord $records,
        private SaveInvoice $invoices,
        private RecordPayment $payments,
        private RetireCatalog $retire,
        private DeleteRecord $delete,
    ) {}

    public function write(Entity $entity, string $id, array $values, User $user, ?SyncModel $current = null): SyncModel
    {
        $values = Validate::normalize($values);
        $target = $current ?? $entity->model();

        return match ($entity) {
            Entity::Invoices => $this->invoices->handle($this->invoiceValues($values, $current), $current, $id),
            Entity::Payments => $this->payments->handle($values, $current, $id),
            Entity::BuildingAliases => $this->catalogs->alias($values, $current, $id),
            Entity::FollowUps => $this->records->handle(
                $target,
                $current instanceof FollowUp ? $values : [...$values, 'user_id' => $user->id],
                $id,
            ),
            default => is_a($entity->model(), CatalogModel::class, true)
                ? $this->catalogs->handle($target, $values, $id)
                : $this->records->handle($target, $values, $id),
        };
    }

    public function remove(SyncModel $model): void
    {
        $model instanceof CatalogModel ? $this->retire->handle($model) : $this->delete->handle($model);
    }

    /**
     * Devices settle invoices locally while offline. Paid is derived here from the
     * recorded payments, so a Paid status that arrives ahead of its payment is ignored.
     */
    private function invoiceValues(array $values, ?Invoice $current): array
    {
        $beforeId = $values['status_before_paid_id'] ?? null;
        unset($values['status_before_paid_id']);

        $status = $this->status($values['payment_status_id'] ?? null);

        if ($status?->effect !== StatusEffect::Paid || $current?->payment_status_id === $status->getKey()) {
            return $values;
        }

        $before = $this->status($beforeId);

        if ($before?->scope === StatusScope::Payment && $before->is_active
            && ! in_array($before->effect, [StatusEffect::Paid, StatusEffect::Canceled], true)) {
            $values['payment_status_id'] = $before->getKey();
        } elseif ($current instanceof Invoice) {
            unset($values['payment_status_id']);
        } else {
            $values['payment_status_id'] = Status::withEffect(StatusScope::Payment, StatusEffect::None)->getKey();
        }

        return $values;
    }

    private function status(mixed $id): ?Status
    {
        return is_string($id) ? Status::query()->find($id) : null;
    }
}
