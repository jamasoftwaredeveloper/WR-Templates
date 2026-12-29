@use('App\Support\Format')
<div>
    <x-header :title="\App\Support\Navigation::label('payments')" :subtitle="__('ui.total').': '.Format::money($sum)" />
    <div class="page">
        <div class="flex flex-wrap items-center gap-2">
            <input type="search" wire:model.live.debounce.300ms="search" class="input w-full sm:max-w-64" placeholder="{{ __('ui.fields.number') }} / {{ __('ui.fields.receipt_number') }}" aria-label="{{ __('ui.search') }}">
            <x-filter model="company" :label="__('ui.fields.company_id')" :options="$companies" />
            <x-filter model="method" :label="__('ui.fields.payment_method_id')" :options="$methods" />
            <x-range />
            @if ($search || $company || $method || $from || $to)
                <button type="button" class="btn btn-ghost" wire:click="clearFilters">{{ __('ui.clear') }}</button>
            @endif
        </div>
        <div class="panel overflow-x-auto">
            <table class="table">
                <thead><tr>
                    <th>{{ __('ui.fields.paid_at') }}</th><th>{{ __('ui.fields.invoice_id') }}</th><th>{{ __('ui.fields.company_id') }}</th>
                    <th>{{ __('ui.fields.payment_method_id') }}</th><th>{{ __('ui.fields.receipt_number') }}</th><th class="text-right!">{{ __('ui.fields.amount') }}</th>
                </tr></thead>
                <tbody>
                    @forelse ($records as $payment)
                        <tr wire:key="{{ $payment->id }}">
                            <td>{{ Format::date($payment->paid_at) }}</td>
                            <td><a class="link" wire:navigate href="{{ route('invoices.edit', $payment->invoice_id) }}">{{ $payment->invoice?->number ?? __('ui.invoices.without_number') }}</a></td>
                            <td>{{ $payment->invoice?->company?->name }}</td>
                            <td>{{ $payment->paymentMethod?->name ?? '—' }}</td>
                            <td>{{ $payment->receipt_number ?? '—' }}</td>
                            <td class="num font-medium">{{ Format::money($payment->amount) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-slate-500">{{ __('ui.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-pager :records="$records" />
    </div>
</div>
