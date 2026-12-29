<?php

declare(strict_types=1);

namespace Wr\Core\Actions;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Wr\Core\Domain\DomainRuleException;
use Wr\Core\Models\BuildingAlias;
use Wr\Core\Models\Cost;
use Wr\Core\Models\ExemptionCertificate;
use Wr\Core\Models\FollowUp;
use Wr\Core\Models\Invoice;
use Wr\Core\Models\InvoiceItem;
use Wr\Core\Models\Payment;
use Wr\Core\Models\Project;
use Wr\Core\Models\SheetRow;
use Wr\Core\Models\SyncModel;

final readonly class DeleteRecord
{
    public function __construct(private RemovePayment $removePayment) {}

    public function handle(SyncModel $record): void
    {
        $allowed = [Project::class, SheetRow::class, Invoice::class, Cost::class, Payment::class, ExemptionCertificate::class, FollowUp::class, BuildingAlias::class];

        if (! in_array($record::class, $allowed, true)) {
            throw new InvalidArgumentException('Unsupported record ['.$record::class.'].');
        }

        if ($record instanceof Payment) {
            $this->removePayment->handle($record);

            return;
        }

        DB::transaction(function () use ($record): void {
            if ($record instanceof Project) {
                $this->checkProject($record);
                $record->followUps()->whereNull('invoice_id')->get()->each->delete();
            }

            if ($record instanceof Invoice) {
                $this->deleteInvoiceChildren($record);
            }

            $record->delete();
        });
    }

    private function checkProject(Project $project): void
    {
        if (InvoiceItem::query()->where('project_id', $project->getKey())->exists()
            || Cost::query()->where('project_id', $project->getKey())->exists()) {
            throw new DomainRuleException('project_in_use');
        }
    }

    private function deleteInvoiceChildren(Invoice $invoice): void
    {
        if ($invoice->payments()->exists()) {
            throw new DomainRuleException('invoice_has_payments');
        }

        foreach (['items', 'taxes', 'costs', 'certificate', 'followUps'] as $relation) {
            $invoice->{$relation}()->get()->each->delete();
        }
    }
}
