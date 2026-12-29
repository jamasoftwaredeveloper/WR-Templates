<?php

declare(strict_types=1);

namespace Wr\Core\Actions;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Wr\Core\Domain\AppliedTax;
use Wr\Core\Domain\DomainRuleException;
use Wr\Core\Domain\InvoiceCalculator;
use Wr\Core\Domain\InvoiceLine;
use Wr\Core\Domain\PaymentRules;
use Wr\Core\Domain\Quantity;
use Wr\Core\Domain\TaxDefinition;
use Wr\Core\Enums\StatusEffect;
use Wr\Core\Models\Company;
use Wr\Core\Models\CompanyTax;
use Wr\Core\Models\Invoice;
use Wr\Core\Models\InvoiceItem;
use Wr\Core\Models\InvoiceTax;
use Wr\Core\Models\Status;
use Wr\Core\Models\Tax;
use Wr\Core\Validation\OperationRules;
use Wr\Core\Validation\Validate;

/**
 * Creates or updates an invoice together with its lines and taxes.
 * New invoices inherit the company's tax setup unless taxes are given.
 * Monetary values are integer cents.
 */
final readonly class SaveInvoice
{
    public function __construct(
        private InvoiceCalculator $calculator,
        private PaymentRules $payments,
        private SettleInvoice $settle,
    ) {}

    public function handle(array $data, ?Invoice $invoice = null, ?string $id = null): Invoice
    {
        if ($invoice !== null) {
            $data = [...$this->children($invoice), ...$data];
        }

        $valid = Validate::run($data, fn (array $data): array => OperationRules::invoice($data, $invoice), $invoice);
        $company = Company::query()->findOrFail($valid['company_id']);

        $taxes = array_key_exists('taxes', $valid)
            ? $this->resolveTaxes($valid['taxes'], $invoice)
            : $this->inheritedTaxes($company);

        $valid['charges_tax'] ??= $company->charges_tax;
        $valid['is_tax_exempt'] ??= false;
        $valid['discount'] = (int) ($valid['discount'] ?? 0);

        $lines = array_map(
            fn (array $item): InvoiceLine => new InvoiceLine((int) $item['unit_price'], (int) ($item['quantity'] ?? Quantity::ONE)),
            array_values($valid['items']),
        );

        try {
            $totals = $this->calculator->totals(
                $lines,
                $valid['discount'],
                array_map(fn (array $tax): TaxDefinition => $tax['definition'], $taxes),
                (bool) $valid['charges_tax'] && ! (bool) $valid['is_tax_exempt'],
            );
        } catch (DomainRuleException $exception) {
            Validate::fail($exception->key === 'discount_exceeds_subtotal' ? 'discount' : 'items', $exception->translated());
        }

        $this->assertPaymentConsistency($valid, $totals->total, $invoice);

        return DB::transaction(function () use ($valid, $invoice, $lines, $taxes, $totals, $id): Invoice {
            $invoice ??= Invoice::withId($id);
            $invoice->fill(Arr::except($valid, ['items', 'taxes']));
            $invoice->forceFill([
                'subtotal' => $totals->subtotal,
                'tax_total' => $totals->taxTotal,
                'total' => $totals->total,
            ])->save();

            $this->saveItems($invoice, array_values($valid['items']), $lines);
            $this->saveTaxes($invoice, $taxes, $totals->taxes);
            $this->settle->handle($invoice);

            return $invoice->fresh(['items', 'taxes', 'paymentStatus', 'company']);
        });
    }

    private function assertPaymentConsistency(array $valid, int $total, ?Invoice $invoice): void
    {
        $paid = $invoice ? (int) $invoice->payments()->sum('amount') : 0;
        $status = Status::query()->findOrFail($valid['payment_status_id']);

        if ($paid > 0 && empty($valid['billing_date'])) {
            Validate::fail('billing_date', __('wr::errors.payment_requires_billing_date'));
        }

        if ($paid > $total) {
            Validate::fail('items', __('wr::errors.total_below_payments'));
        }

        $settled = $this->payments->isSettled($total, $paid);
        $wasPaid = $invoice?->payment_status_id === $status->getKey() && $status->effect === StatusEffect::Paid;

        if ($status->effect === StatusEffect::Paid && ! $settled && ! $wasPaid) {
            Validate::fail('payment_status_id', __('wr::errors.paid_status_requires_payment'));
        }

        if ($status->effect !== StatusEffect::Paid && $status->effect !== StatusEffect::Canceled
            && $settled && $invoice?->paymentStatus?->effect === StatusEffect::Paid) {
            Validate::fail('payment_status_id', __('wr::errors.settled_invoice_must_stay_paid'));
        }
    }

    private function children(Invoice $invoice): array
    {
        return [
            'items' => $invoice->items()->get()->map(fn (InvoiceItem $item): array => [
                'id' => $item->getKey(),
                ...Arr::except(Validate::snapshot($item), ['position']),
            ])->all(),
            'taxes' => $invoice->taxes()->get()->map(fn (InvoiceTax $tax): array => [
                'id' => $tax->getKey(),
                'tax_id' => $tax->tax_id,
                'name' => $tax->name,
                'rate' => $tax->rate,
            ])->all(),
        ];
    }

    /** @return list<array{id: ?string, definition: TaxDefinition}> */
    private function inheritedTaxes(Company $company): array
    {
        return $company->companyTaxes()
            ->with('tax')
            ->orderBy('id')
            ->get()
            ->map(fn (CompanyTax $link): ?Tax => $link->tax)
            ->filter(fn (?Tax $tax): bool => $tax?->is_active === true)
            ->map(fn (Tax $tax): array => ['id' => null, 'definition' => $tax->toDefinition()])
            ->values()
            ->all();
    }

    /** Existing snapshots are kept even if the catalog tax changed later. */
    private function resolveTaxes(array $entries, ?Invoice $invoice): array
    {
        $existing = $invoice?->taxes()->get()->keyBy('id') ?? collect();
        $catalog = Tax::query()->whereKey(array_filter(array_column($entries, 'tax_id')))->get()->keyBy('id');
        $resolved = [];

        foreach (array_values($entries) as $index => $entry) {
            $taxId = $entry['tax_id'] ?? null;
            $previous = isset($entry['id']) ? $existing->get($entry['id']) : null;
            $previous ??= $taxId ? $existing->firstWhere('tax_id', $taxId) : null;

            if ($previous && $previous->tax_id === $taxId) {
                $definition = $taxId
                    ? $previous->toDefinition()
                    : new TaxDefinition($entry['name'], (int) $entry['rate']);
            } elseif ($taxId) {
                $tax = $catalog->get($taxId);

                if (! $tax->is_active) {
                    Validate::fail("taxes.{$index}.tax_id", __('wr::errors.inactive_tax'));
                }

                $previous = null;
                $definition = $tax->toDefinition();
            } else {
                $previous = null;
                $definition = new TaxDefinition($entry['name'], (int) $entry['rate']);
            }

            $id = $previous?->getKey();

            if ($id === null && isset($entry['id']) && ! $existing->has($entry['id'])) {
                $id = $entry['id'];
            }

            $resolved[] = ['id' => $id, 'definition' => $definition];
        }

        return $resolved;
    }

    /**
     * @template T of InvoiceItem|InvoiceTax
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function newChild(string $class, ?string $id, Invoice $invoice): InvoiceItem|InvoiceTax
    {
        $child = $id ? $class::onlyTrashed()->where('invoice_id', $invoice->getKey())->find($id) : null;
        $child ??= $class::withId($id);
        $child->forceFill(['invoice_id' => $invoice->getKey(), 'deleted_at' => null]);

        return $child;
    }

    /** @param list<InvoiceLine> $lines */
    private function saveItems(Invoice $invoice, array $items, array $lines): void
    {
        $existing = $invoice->items()->get()->keyBy('id');
        $kept = [];

        foreach ($items as $position => $entry) {
            $item = $existing->get($entry['id'] ?? '')
                ?? $this->newChild(InvoiceItem::class, $entry['id'] ?? null, $invoice);
            $line = $lines[$position];

            $item->fill([
                ...array_fill_keys(['project_id', 'building_id', 'service_type_id', 'description'], null),
                ...Arr::except($entry, ['id']),
                'quantity' => $line->quantity,
                'unit_price' => $line->unitPrice,
                'position' => $position,
            ]);
            $item->forceFill(['subtotal' => $line->subtotal()])->save();
            $kept[] = $item->getKey();
        }

        $existing->except($kept)->each->delete();
    }

    /** @param list<AppliedTax> $applied */
    private function saveTaxes(Invoice $invoice, array $taxes, array $applied): void
    {
        $existing = $invoice->taxes()->get()->keyBy('id');
        $kept = [];

        foreach ($applied as $index => $tax) {
            $id = $taxes[$index]['id'];
            $model = $id && ! in_array($id, $kept, true)
                ? ($existing->get($id) ?? $this->newChild(InvoiceTax::class, $id, $invoice))
                : new InvoiceTax;

            $model->forceFill([
                'invoice_id' => $invoice->getKey(),
                'tax_id' => $tax->taxId,
                'name' => $tax->name,
                'rate' => $tax->rate,
                'amount' => $tax->amount,
            ])->save();
            $kept[] = $model->getKey();
        }

        $existing->except($kept)->each->delete();
    }
}
