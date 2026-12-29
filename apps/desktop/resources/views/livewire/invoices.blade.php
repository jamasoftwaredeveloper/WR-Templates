@use('App\Support\Format')
@use('Wr\Core\Enums\AlertKind')
@use('Wr\Core\Sync\Entity')
@use('Wr\Core\Sync\Operation')
<div>
    <x-header :title="\App\Support\Navigation::label($sheet)" :subtitle="$template->label.' · '.__('ui.total').': '.Format::money($sum)">
        <x-template-bar :template="$template" :can-rename="$canCreateTemplate" :renaming="$renamingTemplate" />
        @if ($this->canWrite(Entity::Invoices, Operation::Create))
            <a href="{{ route('invoices.create', ['sheet' => $sheet]) }}" wire:navigate class="btn btn-primary"><x-icon name="plus" />{{ __('ui.invoices.new') }}</a>
        @endif
    </x-header>
    <div class="page">
        <div class="flex flex-wrap items-center gap-2">
            <input type="search" wire:model.live.debounce.300ms="search" class="input w-full sm:max-w-64" placeholder="{{ __('ui.invoices.search') }}" aria-label="{{ __('ui.search') }}">
            <x-filter model="status" :label="__('ui.fields.payment_status_id')" :options="$statuses" />
            <x-range />
            @if ($search || $status || $from || $to)
                <button type="button" class="btn btn-ghost" wire:click="clearFilters">{{ __('ui.clear') }}</button>
            @endif
        </div>
        <div class="panel overflow-x-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('ui.fields.number') }}</th>
                        <th>{{ __('ui.fields.company_id') }}</th>
                        <th>{{ __('ui.fields.payment_status_id') }}</th>
                        <th>{{ __('ui.fields.billing_date') }}</th>
                        <th class="text-right!">{{ __('ui.total') }}</th>
                        <th class="text-right!">{{ __('ui.balance') }}</th>
                        <th class="text-right!">{{ __('ui.profit') }}</th>
                        <th class="text-right!">{{ __('ui.delay') }}</th>
                        <th>{{ __('ui.alerts') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($records as $row)
                        @php
                            $m = $metrics[$row->id];
                            $byKind = collect($alerts[$row->id])->keyBy(fn ($a) => $a->kind->value);
                            $tone = fn (AlertKind $kind) => $byKind->has($kind->value) ? 'background-color: '.Format::color($byKind[$kind->value]->color).'33' : '';
                        @endphp
                        <tr wire:key="{{ $row->id }}" @class(['opacity-60' => $m->isCanceled])>
                            <td style="{{ $tone(AlertKind::FinishedWithoutInvoice) }}">
                                <a wire:navigate href="{{ route('invoices.edit', $row->id) }}" class="link">{{ $row->number ?? __('ui.invoices.without_number') }}</a>
                            </td>
                            <td>{{ $row->company?->name }}</td>
                            <td><x-status :status="$row->paymentStatus" /></td>
                            <td class="whitespace-nowrap">{{ Format::date($row->billing_date) }}</td>
                            <td class="num">{{ Format::money($row->total) }}</td>
                            <td class="num">{{ Format::money($m->balance) }}</td>
                            <td @class(['num', 'font-medium text-red-700' => $m->netProfit < 0]) style="{{ $tone(AlertKind::NegativeProfit) }}">{{ Format::money($m->netProfit) }}</td>
                            <td class="num" style="{{ $tone(AlertKind::PaymentDelay) }}">{{ $m->isPaid ? __('ui.ok') : ($m->delayDays === null ? '—' : __('ui.days', ['count' => $m->delayDays])) }}</td>
                            <td><x-alerts :alerts="$alerts[$row->id]" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="py-10 text-center text-slate-500">{{ __('ui.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <x-pager :records="$records" />
    </div>
</div>
