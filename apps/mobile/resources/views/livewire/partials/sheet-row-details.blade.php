@use('App\Support\Format')
<div class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2 xl:grid-cols-3">
    <div class="sm:col-span-2 xl:col-span-3">
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.description') }}</div>
        <p class="mt-1 whitespace-pre-line text-ink">{{ $row->description ?: '—' }}</p>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.building_id') }}</div>
        <div class="mt-1">{{ $row->building?->name ?? '—' }}</div>
        @if ($row->building?->address)
            <div class="text-xs text-gray-500">{{ $row->building->address }}</div>
        @endif
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.service_type_id') }}</div>
        <div class="mt-1">{{ $row->serviceType?->name ?? '—' }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.status_id') }}</div>
        <div class="mt-1"><x-status :status="$row->status" /></div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.invoice_number') }}</div>
        <div class="mt-1">{{ $row->invoice_number ?: '—' }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.po_status_id') }}</div>
        <div class="mt-1">{{ $row->poStatus?->name ?? '—' }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.po_number') }}</div>
        <div class="mt-1">{{ $row->po_number ?: '—' }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.submission_date') }}</div>
        <div class="mt-1">{{ Format::date($row->submission_date) }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.follow_up_date') }}</div>
        <div class="mt-1">{{ Format::date($row->follow_up_date) }}</div>
    </div>
    <div>
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.estimate_number') }}</div>
        <div class="mt-1">{{ $row->estimate_number ?: '—' }}</div>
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
    <div class="sm:col-span-2 xl:col-span-3">
        <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.comment') }}</div>
        <p class="mt-1 whitespace-pre-line text-ink">{{ $row->comment ?: '—' }}</p>
    </div>
</div>
