<?php

declare(strict_types=1);

namespace Wr\Core\Validation;

use Closure;
use Illuminate\Validation\Rule;
use Wr\Core\Domain\Money;
use Wr\Core\Domain\Quantity;
use Wr\Core\Domain\TaxRate;
use Wr\Core\Enums\CostType;
use Wr\Core\Enums\StatusScope;
use Wr\Core\Models\Cost;
use Wr\Core\Models\ExemptionCertificate;
use Wr\Core\Models\FollowUp;
use Wr\Core\Models\Invoice;
use Wr\Core\Models\InvoiceItem;
use Wr\Core\Models\InvoiceTax;
use Wr\Core\Models\Payment;
use Wr\Core\Models\Project;
use Wr\Core\Models\SheetRow;

final class OperationRules
{
    public static function project(array $data, ?Project $current = null): array
    {
        return [
            'company_id' => Fields::catalog('companies', true, $current?->company_id),
            'building_id' => Fields::catalog('buildings', false, $current?->building_id),
            'project_type_id' => Fields::catalog('project_types', false, $current?->project_type_id),
            'service_type_id' => Fields::catalog('service_types', false, $current?->service_type_id),
            'status_id' => Fields::status(StatusScope::Project, true, $current?->status_id),
            'description' => Fields::text(5000),
            'estimate_number' => Fields::text(50),
            'start_date' => ['nullable', Fields::DATE],
            'end_date' => Fields::dateFrom($data, 'start_date'),
            'payment_status_id' => Fields::status(StatusScope::Payment, false, $current?->payment_status_id),
            'invoice_number' => Fields::text(50),
            'billing_date' => ['nullable', Fields::DATE],
            'subtotal' => Fields::amount(),
            'employer_payment' => Fields::amount(),
            'operative_cost' => Fields::amount(),
            'payment_date' => ['nullable', Fields::DATE],
            'payment_method_id' => Fields::catalog('payment_methods', false, $current?->payment_method_id),
            'receipt_number' => Fields::text(50),
            'is_tax_exempt' => ['sometimes', 'boolean'],
            'certificate_status_id' => Fields::status(StatusScope::Certificate, false, $current?->certificate_status_id),
        ];
    }

    public static function sheetRow(array $data, ?SheetRow $current = null): array
    {
        return [
            'status_id' => Fields::status(StatusScope::Payment, false, $current?->status_id),
            'building_id' => Fields::catalog('buildings', false, $current?->building_id),
            'service_type_id' => Fields::catalog('service_types', false, $current?->service_type_id),
            'description' => Fields::text(5000),
            'invoice_number' => Fields::text(50),
            'po_status_id' => Fields::status(StatusScope::PurchaseOrder, false, $current?->po_status_id),
            'po_number' => Fields::text(50),
            'submission_date' => ['nullable', Fields::DATE],
            'subtotal' => Fields::amount(),
            'follow_up_date' => ['nullable', Fields::DATE],
            'estimate_number' => Fields::text(50),
            'comment' => Fields::text(5000),
        ];
    }

    public static function invoice(array $data, ?Invoice $current = null): array
    {
        $companyId = is_string($data['company_id'] ?? null) ? $data['company_id'] : null;
        $items = $current?->items()->get();
        $taxes = $current?->taxes()->get();

        return [
            'company_id' => Fields::catalog('companies', true, $current?->company_id),
            'number' => [
                'bail', ...Fields::text(50),
                Rule::unique('invoices', 'number')->ignore($current?->getKey())->whereNull('deleted_at')
                    ->when(CatalogScope::records(), fn ($rule, string $id) => $rule->where('template_id', $id)),
            ],
            'payment_status_id' => Fields::status(StatusScope::Payment, true, $current?->payment_status_id),
            'billing_date' => ['nullable', Fields::DATE],
            'submission_date' => ['nullable', Fields::DATE],
            'po_status_id' => Fields::status(StatusScope::PurchaseOrder, false, $current?->po_status_id),
            'po_number' => Fields::text(50),
            'charges_tax' => [$current ? 'required' : 'sometimes', 'boolean'],
            'is_tax_exempt' => ['sometimes', 'boolean'],
            'discount' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:'.Money::MAX],
            'comment' => Fields::text(5000),

            'items' => ['present', 'array', 'max:500'],
            'items.*' => ['array'],
            'items.*.id' => ['nullable', 'uuid', 'distinct', self::childId(InvoiceItem::class, $items?->modelKeys() ?? [], $current)],
            'items.*.project_id' => ['nullable', 'uuid', Fields::exists('projects')->where('company_id', $companyId)],
            'items.*.building_id' => self::itemCatalog('buildings', $items?->pluck('building_id')->filter()->all() ?? []),
            'items.*.service_type_id' => self::itemCatalog('service_types', $items?->pluck('service_type_id')->filter()->all() ?? []),
            'items.*.description' => Fields::text(5000),
            'items.*.quantity' => ['sometimes', 'integer', 'min:1', 'max:'.Quantity::MAX],
            'items.*.unit_price' => Fields::money(),

            'taxes' => [$current ? 'present' : 'sometimes', 'array', 'max:20'],
            'taxes.*' => ['array'],
            'taxes.*.id' => ['nullable', 'uuid', 'distinct', self::childId(InvoiceTax::class, $taxes?->modelKeys() ?? [], $current)],
            'taxes.*.tax_id' => ['nullable', 'uuid', 'distinct', Fields::exists('taxes')],
            'taxes.*.name' => ['required_without:taxes.*.tax_id', 'string', 'max:255'],
            'taxes.*.rate' => ['required_without:taxes.*.tax_id', 'integer', 'min:0', 'max:'.TaxRate::FULL],
        ];
    }

    public static function cost(array $data, ?Cost $current = null): array
    {
        $invoiceId = $data['invoice_id'] ?? null;
        $companyId = is_string($invoiceId) ? Invoice::query()->whereKey($invoiceId)->value('company_id') : null;

        return [
            'invoice_id' => [...Fields::ref('invoices'), ...($current ? [Rule::in([$current->invoice_id])] : [])],
            'project_id' => ['nullable', 'uuid', Fields::exists('projects')->where('company_id', $companyId)],
            'type' => ['required', Rule::enum(CostType::class)],
            'amount' => Fields::money(1),
            'description' => Fields::text(500),
            'incurred_on' => ['nullable', Fields::DATE],
        ];
    }

    public static function payment(?Payment $current = null): array
    {
        return [
            'invoice_id' => [...Fields::ref('invoices'), ...($current ? [Rule::in([$current->invoice_id])] : [])],
            'paid_at' => ['required', Fields::DATE],
            'amount' => Fields::money(1),
            'payment_method_id' => Fields::catalog('payment_methods', false, $current?->payment_method_id),
            'receipt_number' => Fields::text(50),
        ];
    }

    public static function certificate(array $data, ?ExemptionCertificate $current = null): array
    {
        return [
            'invoice_id' => [
                'bail', ...Fields::ref('invoices'),
                Rule::unique('exemption_certificates', 'invoice_id')->ignore($current?->getKey())->whereNull('deleted_at'),
            ],
            'status_id' => Fields::status(StatusScope::Certificate, true, $current?->status_id),
            'requested_on' => ['nullable', Fields::DATE],
            'received_on' => Fields::dateFrom($data, 'requested_on'),
            'reference' => Fields::text(100),
        ];
    }

    public static function followUp(array $data, ?FollowUp $current = null): array
    {
        return [
            'invoice_id' => [...Fields::ref('invoices', false), 'required_without:project_id'],
            'project_id' => [...Fields::ref('projects', false), 'required_without:invoice_id'],
            'followed_up_on' => ['required', Fields::DATE],
            'next_follow_up_on' => Fields::dateFrom($data, 'followed_up_on'),
            'note' => Fields::text(5000, true),
            'user_id' => Fields::catalog('users', false, $current?->user_id),
        ];
    }

    /**
     * Accepts a child of this invoice or an identifier not used yet,
     * so devices can keep the identifiers they generated offline.
     *
     * @param  class-string<InvoiceItem|InvoiceTax>  $model
     */
    private static function childId(string $model, array $currentIds, ?Invoice $invoice): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($model, $currentIds, $invoice): void {
            if (! is_string($value) || in_array($value, $currentIds, true)) {
                return;
            }

            $taken = $model::withTrashed()->whereKey($value)->first(['invoice_id']);

            if ($taken !== null && ($invoice === null || $taken->invoice_id !== $invoice->getKey())) {
                $fail(__('wr::errors.foreign_child'));
            }
        };
    }

    private static function itemCatalog(string $table, array $currentIds): array
    {
        return ['nullable', 'uuid', Fields::exists($table)->where(
            fn ($query) => $query->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $currentIds)),
        )];
    }
}
