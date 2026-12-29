@use('App\Support\Format')
<div class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2 xl:grid-cols-3">
    <div class="sm:col-span-2 xl:col-span-3">
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.description') }}</div>
        <p class="mt-1 whitespace-pre-line text-ink">{{ $row->description ?: '—' }}</p>
        <div class="mt-2"><x-alerts :alerts="$alerts[$row->id] ?? []" /></div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.project_status_id') }}</div>
        <div class="mt-1"><x-status :status="$row->status" /></div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.payment_status_id') }}</div>
        <div class="mt-1"><x-status :status="$row->paymentStatus" /></div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.company_id') }}</div>
        <div class="mt-1">{{ $row->company?->name ?? '—' }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.building_id') }}</div>
        <div class="mt-1">{{ $row->building?->name ?? '—' }}</div>
        @if ($row->building?->address)
            <div class="text-xs text-gray-500">{{ $row->building->address }}</div>
        @endif
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.project_type_id') }}</div>
        <div class="mt-1">{{ $row->projectType?->name ?? '—' }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.service_type_id') }}</div>
        <div class="mt-1">{{ $row->serviceType?->name ?? '—' }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.estimate_number') }}</div>
        <div class="mt-1">{{ $row->estimate_number ?: '—' }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.projects.items') }}</div>
        <div class="mt-1 tabular-nums">{{ $row->item_number ? '#'.$row->item_number : __('ui.provisional') }} · {{ trans_choice('ui.projects.item_count', $row->invoice_items_count) }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.start_date') }}</div>
        <div class="mt-1">{{ Format::date($row->start_date) }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.end_date') }}</div>
        <div class="mt-1">{{ Format::date($row->end_date) }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.invoice_number') }}</div>
        <div class="mt-1">{{ $row->invoice_number ?: '—' }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.billing_date') }}</div>
        <div class="mt-1">{{ Format::date($row->billing_date) }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.subtotal') }}</div>
        <div class="mt-1 tabular-nums">{{ $row->subtotal === null ? '—' : Format::money($row->subtotal) }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.tax_value') }}</div>
        <div class="mt-1 tabular-nums">{{ $row->tax_value === null ? '—' : Format::money($row->tax_value) }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.total') }}</div>
        <div class="mt-1 tabular-nums">{{ $row->total === null ? '—' : Format::money($row->total) }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.employer_payment') }}</div>
        <div class="mt-1 tabular-nums">{{ $row->employer_payment === null ? '—' : Format::money($row->employer_payment) }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.operative_cost') }}</div>
        <div class="mt-1 tabular-nums">{{ $row->operative_cost === null ? '—' : Format::money($row->operative_cost) }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.net_income') }}</div>
        <div @class(['mt-1 tabular-nums', 'font-medium text-red-700' => $row->net_income !== null && $row->net_income < 0])>{{ $row->net_income === null ? '—' : Format::money($row->net_income) }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.payment_date') }}</div>
        <div class="mt-1">{{ Format::date($row->payment_date) }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.payment_method_id') }}</div>
        <div class="mt-1">{{ $row->paymentMethod?->name ?? '—' }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.receipt_number') }}</div>
        <div class="mt-1">{{ $row->receipt_number ?: '—' }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.is_tax_exempt') }}</div>
        <div class="mt-1">{{ __($row->is_tax_exempt ? 'ui.yes' : 'ui.no') }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.certificate_status_id') }}</div>
        <div class="mt-1">{{ $row->certificateStatus?->name ?? '—' }}</div>
    </div>
</div>
