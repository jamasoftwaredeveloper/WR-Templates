<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Wr\Core\Actions\DeleteRecord;
use Wr\Core\Actions\RecordPayment;
use Wr\Core\Actions\RetireCatalog;
use Wr\Core\Actions\SaveCatalog;
use Wr\Core\Actions\SaveInvoice;
use Wr\Core\Actions\SaveRecord;
use Wr\Core\Enums\RetirementOutcome;
use Wr\Core\Models\CatalogModel;
use Wr\Core\Models\FollowUp;
use Wr\Core\Models\SyncModel;
use Wr\Core\Sync\Entity;
use Wr\Core\Sync\Operation;
use Wr\Core\Validation\Validate;

/** Saves operational records and catalogs straight into MySQL. */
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

    public function save(Entity $entity, array $data, ?string $id = null): SyncModel
    {
        $this->authorize($entity, $id === null ? Operation::Create : Operation::Update);

        return DB::transaction(function () use ($entity, $data, $id): SyncModel {
            $current = $id === null ? null : $entity->model()::query()->findOrFail($id);
            $values = Arr::only(Validate::normalize($data), $entity->writableFields());
            unset($values['status_before_paid_id']);

            $model = $this->write($entity, $id, $values, $current);

            return $entity->model()::query()->findOrFail($model->getKey());
        });
    }

    public function remove(Entity $entity, string $id): RetirementOutcome
    {
        $this->authorize($entity, Operation::Delete);

        return DB::transaction(function () use ($entity, $id): RetirementOutcome {
            $current = $entity->model()::query()->findOrFail($id);

            if ($current instanceof CatalogModel) {
                return $this->retire->handle($current);
            }

            $this->delete->handle($current);

            return RetirementOutcome::Deleted;
        });
    }

    public function authorize(Entity $entity, Operation $operation): void
    {
        $user = Auth::user();

        if (! $entity->isWritable() || $user === null || ! $user->hasPermission($entity->permissionFor($operation))) {
            throw new AuthorizationException(__('app.forbidden'));
        }
    }

    private function write(Entity $entity, ?string $id, array $values, ?SyncModel $current): SyncModel
    {
        $target = $current ?? $entity->model();

        return match ($entity) {
            Entity::Invoices => $this->invoices->handle($values, $current, $id),
            Entity::Payments => $this->payments->handle($values, $current, $id),
            Entity::BuildingAliases => $this->catalogs->alias($values, $current, $id),
            Entity::FollowUps => $this->records->handle(
                $target,
                $current instanceof FollowUp ? $values : [...$values, 'user_id' => Auth::id()],
                $id,
            ),
            default => is_a($entity->model(), CatalogModel::class, true)
                ? $this->catalogs->handle($target, $values, $id)
                : $this->records->handle($target, $values, $id),
        };
    }
}
