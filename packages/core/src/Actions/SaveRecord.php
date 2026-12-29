<?php

declare(strict_types=1);

namespace Wr\Core\Actions;

use InvalidArgumentException;
use Wr\Core\Domain\SheetTotals;
use Wr\Core\Models\Cost;
use Wr\Core\Models\ExemptionCertificate;
use Wr\Core\Models\FollowUp;
use Wr\Core\Models\InvoiceItem;
use Wr\Core\Models\Project;
use Wr\Core\Models\SheetRow;
use Wr\Core\Models\SyncModel;
use Wr\Core\Validation\CatalogScope;
use Wr\Core\Validation\OperationRules;
use Wr\Core\Validation\Validate;

/** Validated create and update for the standalone operational records. */
final class SaveRecord
{
    /** @param class-string<SyncModel>|SyncModel $target */
    public function handle(string|SyncModel $target, array $data, ?string $id = null): SyncModel
    {
        [$class, $current] = is_string($target) ? [$target, null] : [$target::class, $target];

        $rules = match ($class) {
            Project::class => fn (array $all): array => OperationRules::project($all, $current),
            SheetRow::class => fn (array $all): array => OperationRules::sheetRow($all, $current),
            Cost::class => fn (array $all): array => OperationRules::cost($all, $current),
            ExemptionCertificate::class => fn (array $all): array => OperationRules::certificate($all, $current),
            FollowUp::class => fn (array $all): array => OperationRules::followUp($all, $current),
            default => throw new InvalidArgumentException("Unsupported record [{$class}]."),
        };

        $valid = Validate::run($data, $rules, $current);

        if ($current instanceof Project && $valid['company_id'] !== $current->company_id
            && (InvoiceItem::query()->where('project_id', $current->getKey())->exists()
                || Cost::query()->where('project_id', $current->getKey())->exists())) {
            Validate::fail('company_id', __('wr::errors.project_in_use'));
        }

        $record = $current ?? $class::withId($id);
        $record->fill($valid);

        if ($record instanceof Project) {
            $record->forceFill(SheetTotals::forProject(
                $record->subtotal,
                (bool) $record->is_tax_exempt,
                (int) ($record->employer_payment ?? 0),
                (int) ($record->operative_cost ?? 0),
            ));

            if ($record->item_number === null) {
                $record->template_id ??= CatalogScope::records();
                $record->item_number = ((int) Project::withoutGlobalScopes()->withTrashed()
                    ->where('template_id', $record->template_id)
                    ->when($record->exists, fn ($query) => $query->whereKeyNot($record->getKey()))
                    ->max('item_number')) + 1;
            }
        }

        if ($record instanceof SheetRow) {
            $record->forceFill(SheetTotals::forRow($record->subtotal));
        }

        $record->save();

        return $record->refresh();
    }
}
