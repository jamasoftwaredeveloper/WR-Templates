<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Forms\FormSchema;
use App\Forms\Schemas;
use App\Livewire\Concerns\EditsRecord;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Wr\Core\Domain\Money;
use Wr\Core\Enums\Permission;
use Wr\Core\Models\Invoice;
use Wr\Core\Sync\Entity;
use Wr\Core\Sync\EntityGroup;

/** Lists and edits the records attached to an invoice, a project or a building. */
class Related extends Page
{
    use EditsRecord {
        create as editRecordCreate;
        edit as editRecordEdit;
        save as editRecordSave;
        delete as editRecordDelete;
    }

    #[Locked]
    public Entity $kind;

    #[Locked]
    public string $parentKey;

    #[Locked]
    public string $parentId;

    #[Locked]
    public bool $readonly = false;

    protected function permitted(): ?Permission
    {
        return null;
    }

    public function mount(string $entity, string $parentKey, string $parentId, bool $readonly = false): void
    {
        $this->kind = Entity::from($entity);
        $this->readonly = $readonly;

        $allowed = match ($this->kind) {
            Entity::Costs, Entity::Payments, Entity::ExemptionCertificates => ['invoice_id'],
            Entity::FollowUps => ['invoice_id', 'project_id'],
            Entity::BuildingAliases => ['building_id'],
            default => [],
        };

        abort_unless(in_array($parentKey, $allowed, true), 404);
        abort_unless($this->can($this->viewPermission()), 403);

        $this->parentKey = $parentKey;
        $this->parentId = $parentId;
    }

    public function hydrate(): void
    {
        abort_unless($this->can($this->viewPermission()), 403);
    }

    public function create(): void
    {
        abort_if($this->readonly, 403);
        $this->editRecordCreate();
    }

    public function edit(string $id): void
    {
        abort_if($this->readonly, 403);
        $this->editRecordEdit($id);
    }

    public function save(): void
    {
        abort_if($this->readonly, 403);
        $this->editRecordSave();
    }

    public function delete(string $id): void
    {
        abort_if($this->readonly, 403);
        $this->editRecordDelete($id);
    }

    private function viewPermission(): Permission
    {
        return $this->kind->group() === EntityGroup::Catalog ? Permission::CatalogsView : Permission::OperationsView;
    }

    protected function schema(): FormSchema
    {
        $companyId = $this->kind === Entity::Costs ? Invoice::query()->whereKey($this->parentId)->value('company_id') : null;

        return Schemas::for($this->kind, $companyId);
    }

    protected function fixedValues(): array
    {
        return [$this->parentKey => $this->parentId];
    }

    protected function newDefaults(): array
    {
        if ($this->kind !== Entity::Payments) {
            return [];
        }

        $invoice = Invoice::with('payments')->find($this->parentId);
        $balance = $invoice ? max(0, $invoice->total - $invoice->paidAmount()) : 0;

        return $balance > 0 ? ['amount' => Money::toDecimal($balance)] : [];
    }

    protected function afterWrite(): void
    {
        $this->dispatch('related-updated');
    }

    protected function showErrors(array $errors, string $prefix): void
    {
        if (isset($errors[$this->parentKey])) {
            $errors['general'] = $errors[$this->parentKey];
            unset($errors[$this->parentKey]);
        }

        parent::showErrors($errors, $prefix);
    }

    #[On('invoice-saved')]
    public function refresh(): void
    {
        //
    }

    public function render()
    {
        $with = match ($this->kind) {
            Entity::Costs => ['project.building'],
            Entity::Payments => ['paymentMethod'],
            Entity::ExemptionCertificates => ['status'],
            Entity::FollowUps => ['user'],
            default => [],
        };

        $order = match ($this->kind) {
            Entity::Payments => 'paid_at',
            Entity::FollowUps => 'followed_up_on',
            Entity::Costs => 'incurred_on',
            Entity::BuildingAliases => 'alias',
            default => 'id',
        };

        $records = $this->kind->model()::query()->with($with)
            ->where($this->parentKey, $this->parentId)
            ->when($this->parentKey === 'project_id', fn ($query) => $query->whereNull('invoice_id'))
            ->orderBy($order, $this->kind === Entity::BuildingAliases ? 'asc' : 'desc')
            ->orderByDesc('id')
            ->get();

        return view('livewire.related', [
            'entity' => $this->kind,
            'schema' => $this->schema(),
            'records' => $records,
            'canAdd' => $this->kind !== Entity::ExemptionCertificates || $records->isEmpty(),
        ]);
    }
}
