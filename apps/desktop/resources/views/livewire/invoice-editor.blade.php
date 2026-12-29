@use('App\Support\Format')
@use('Wr\Core\Domain\TaxRate')
@use('Wr\Core\Sync\Entity')
@use('Wr\Core\Sync\Operation')
@php
    $known = collect(['company_id', 'number', 'payment_status_id', 'billing_date', 'submission_date', 'po_status_id', 'po_number', 'charges_tax', 'is_tax_exempt', 'discount', 'comment', 'items', 'taxes'])->map(fn ($f) => 'form.'.$f)->all();
    $selectedTaxes = collect($form['taxes'])->pluck('tax_id')->filter()->flip();
    $inline = 'input py-1! px-1.5! text-[13px]!';
@endphp
<div>
    <x-header :title="$invoice ? ($invoice->number ? __('ui.invoices.invoice', ['number' => $invoice->number]) : __('ui.fields.invoice_id').' · '.__('ui.invoices.without_number')) : __('ui.invoices.new')" :subtitle="$invoice?->company?->name">
        <a href="{{ $this->backRoute() }}" wire:navigate class="btn"><x-icon name="back" />{{ __('ui.back') }}</a>
        @if ($invoice && $this->canWrite(Entity::Invoices, Operation::Delete))
            <button type="button" class="btn btn-danger" wire:click="delete" wire:confirm="{{ __('ui.confirm_delete') }}">{{ __('ui.delete') }}</button>
        @endif
        @if ($editable)
            <button type="submit" form="invoice-form" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">{{ __('ui.save') }}</button>
        @endif
    </x-header>

    @if ($invoiceId && ! $invoice)
        <p class="p-4 sm:p-6">{{ __('ui.record_missing') }}</p>
    @else
    <div class="grid grid-cols-1 items-start gap-5 p-4 sm:p-6 xl:grid-cols-[minmax(0,1fr)_19rem]">
        <div class="min-w-0 space-y-5">
            <form id="invoice-form" wire:submit="save" class="space-y-5">
                <x-errors :except="$known" />
                <fieldset @disabled(! $editable) class="space-y-5">
                    <section class="panel grid grid-cols-1 gap-3 p-4 sm:grid-cols-2 xl:grid-cols-4">
                        <x-field name="company_id" :options="$companies" required live class="sm:col-span-2" />
                        <x-field name="number" />
                        <x-field name="payment_status_id" :options="$statuses" required />
                        <x-field name="billing_date" type="date" />
                        <x-field name="submission_date" type="date" />
                        <x-field name="po_status_id" :options="$poStatuses" />
                        <x-field name="po_number" />
                        <x-field name="comment" type="textarea" class="sm:col-span-2 xl:col-span-4" />
                        @error('form.charges_tax') <p class="error sm:col-span-2 xl:col-span-4">{{ $message }}</p> @enderror
                        @error('form.is_tax_exempt') <p class="error sm:col-span-2 xl:col-span-4">{{ $message }}</p> @enderror
                    </section>

                    <section class="panel">
                        <div class="flex items-center justify-between px-4 py-3">
                            <h2 class="panel-title">{{ __('ui.invoices.items') }}</h2>
                            @if ($editable)
                                <button type="button" class="btn btn-sm" wire:click="addItem"><x-icon name="plus" class="size-3.5!" />{{ __('ui.invoices.add_item') }}</button>
                            @endif
                        </div>
                        @error('form.items') <p class="error px-4 pb-2">{{ $message }}</p> @enderror
                        <div class="divide-y divide-line border-t border-line">
                            @foreach ($form['items'] as $i => $item)
                                @php $prefix = "form.items.$i."; @endphp
                                <div wire:key="item-{{ $item['id'] }}" class="space-y-1.5 px-4 py-2.5">
                                    <div class="grid grid-cols-[minmax(0,1fr)_4.5rem_7rem_6rem_auto] items-center gap-1.5">
                                        <input wire:model="{{ $prefix }}description" class="{{ $inline }}" placeholder="{{ __('ui.fields.description') }}" aria-label="{{ __('ui.fields.description') }}">
                                        <input wire:model.live.debounce.400ms="{{ $prefix }}quantity" inputmode="decimal" class="{{ $inline }} text-right tabular-nums" placeholder="{{ __('ui.fields.quantity') }}" aria-label="{{ __('ui.fields.quantity') }}" title="{{ __('ui.fields.quantity') }}">
                                        <input wire:model.live.debounce.400ms="{{ $prefix }}unit_price" inputmode="decimal" class="{{ $inline }} text-right tabular-nums" placeholder="{{ __('ui.fields.unit_price') }}" aria-label="{{ __('ui.fields.unit_price') }}" title="{{ __('ui.fields.unit_price') }}">
                                        <div class="num text-[13px] font-medium">{{ Format::lineTotal($item) }}</div>
                                        @if ($editable)
                                            <div class="flex">
                                                <button type="button" class="btn btn-ghost btn-sm" wire:click="duplicateItem({{ $i }})" aria-label="{{ __('ui.invoices.duplicate') }}" title="{{ __('ui.invoices.duplicate') }}"><x-icon name="copy" class="size-3.5!" /></button>
                                                <button type="button" class="btn btn-ghost btn-sm text-red-600!" wire:click="removeItem({{ $i }})" aria-label="{{ __('ui.delete') }}" title="{{ __('ui.delete') }}"><x-icon name="trash" class="size-3.5!" /></button>
                                            </div>
                                        @else <span></span> @endif
                                    </div>
                                    <div class="grid grid-cols-3 gap-1.5">
                                        @foreach (['project_id' => $projects, 'building_id' => $buildings, 'service_type_id' => $services] as $field => $options)
                                            <select {{ $field === 'project_id' ? 'wire:model.live' : 'wire:model' }}="{{ $prefix.$field }}" class="{{ $inline }} text-slate-600!" aria-label="{{ __('ui.fields.'.$field) }}">
                                                <option value="">{{ __('ui.fields.'.$field) }}</option>
                                                @foreach ($options as $value => $text)
                                                    <option value="{{ $value }}">{{ $text }}</option>
                                                @endforeach
                                            </select>
                                        @endforeach
                                    </div>
                                    @foreach ($errors->get($prefix.'*') as $messages)
                                        <p class="error">{{ $messages[0] }}</p>
                                    @endforeach
                                </div>
                            @endforeach
                        </div>
                    </section>

                    <section class="panel space-y-3 p-4">
                        <div class="flex flex-wrap items-end gap-x-6 gap-y-2">
                            <x-field name="discount" live="live.debounce.400ms" inputmode="decimal" placeholder="0.00" class="w-36" />
                            <x-field name="charges_tax" type="checkbox" live />
                            <x-field name="is_tax_exempt" type="checkbox" live />
                        </div>
                        @if ($form['charges_tax'])
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-xs font-medium text-slate-600">{{ __('ui.fields.taxes') }}:</span>
                                @foreach ($taxOptions as $taxId => $text)
                                    <label class="chip cursor-pointer px-2.5! py-1!"><input type="checkbox" class="accent-accent" wire:click="toggleTax('{{ $taxId }}')" @checked($selectedTaxes->has($taxId))>{{ $text }}</label>
                                @endforeach
                                @if ($editable)
                                    <button type="button" class="btn btn-ghost btn-sm" wire:click="addCustomTax"><x-icon name="plus" class="size-3.5!" />{{ __('ui.invoices.custom_tax') }}</button>
                                @endif
                            </div>
                            @foreach ($form['taxes'] as $i => $tax)
                                @continue(! empty($tax['tax_id']))
                                <div wire:key="tax-{{ $tax['id'] }}" class="flex items-center gap-2">
                                    <input wire:model.live.debounce.400ms="form.taxes.{{ $i }}.name" class="input max-w-56" placeholder="{{ __('ui.fields.name') }}" aria-label="{{ __('ui.fields.name') }}">
                                    <input wire:model.live.debounce.400ms="form.taxes.{{ $i }}.rate" class="input max-w-32" inputmode="decimal" placeholder="{{ __('ui.fields.rate') }}" aria-label="{{ __('ui.fields.rate') }}">
                                    <button type="button" class="btn btn-ghost btn-sm" wire:click="removeTax({{ $i }})" aria-label="{{ __('ui.delete') }}"><x-icon name="trash" class="size-3.5!" /></button>
                                </div>
                            @endforeach
                        @endif
                        @error('form.taxes') <p class="error">{{ $message }}</p> @enderror
                        @foreach (collect($errors->get('form.taxes.*'))->flatten()->unique() as $message)
                            <p class="error">{{ $message }}</p>
                        @endforeach
                    </section>
                </fieldset>
            </form>

            <section class="panel p-4" x-data="{ tab: @entangle('tab') }">
                @if ($invoice)
                    <div class="mb-4 flex gap-1 border-b border-line" role="tablist">
                        @foreach (['payments' => 'payments', 'costs' => 'costs', 'exemption_certificates' => 'exemption_certificates', 'follow_ups' => 'follow_ups'] as $key => $entityName)
                            <button type="button" role="tab" x-on:click="tab = '{{ $key }}'" :aria-selected="tab === '{{ $key }}'"
                                    :class="tab === '{{ $key }}' ? 'border-accent text-accent' : 'border-transparent text-slate-500'"
                                    class="-mb-px border-b-2 px-3 py-2 font-medium">{{ __('ui.entities.'.$entityName) }}</button>
                        @endforeach
                    </div>
                    @foreach (['payments', 'costs', 'exemption_certificates', 'follow_ups'] as $entityName)
                        <div x-show="tab === '{{ $entityName }}'" x-cloak>
                            <livewire:related :entity="$entityName" parent-key="invoice_id" :parent-id="$invoice->id" :key="$entityName.'-'.$invoice->id" />
                        </div>
                    @endforeach
                @else
                    <p class="text-slate-500">{{ __('ui.invoices.save_first') }}</p>
                @endif
            </section>
        </div>

        <aside class="panel sticky top-5 space-y-3 p-4">
            <h2 class="panel-title">{{ __('ui.invoices.summary') }}</h2>
            @if ($totals)
                <dl class="space-y-1.5">
                    <div class="flex justify-between"><dt>{{ __('ui.subtotal') }}</dt><dd class="tabular-nums">{{ Format::money($totals->subtotal) }}</dd></div>
                    @if ($totals->discount)
                        <div class="flex justify-between"><dt>{{ __('ui.fields.discount') }}</dt><dd class="tabular-nums">−{{ Format::money($totals->discount) }}</dd></div>
                    @endif
                    @foreach ($totals->taxes as $tax)
                        <div class="flex justify-between text-slate-600"><dt>{{ $tax->name }} ({{ TaxRate::toPercent($tax->rate) }}%)</dt><dd class="tabular-nums">{{ Format::money($tax->amount) }}</dd></div>
                    @endforeach
                    <div class="flex justify-between border-t border-line pt-2 text-base font-semibold"><dt>{{ __('ui.total') }}</dt><dd class="tabular-nums" data-total>{{ Format::money($totals->total) }}</dd></div>
                </dl>
            @else
                <p class="text-slate-500">{{ __('ui.invoices.invalid_totals') }}</p>
            @endif

            @if ($metrics)
                <dl class="space-y-1.5 border-t border-line pt-3">
                    <div class="flex justify-between"><dt>{{ __('ui.paid') }}</dt><dd class="tabular-nums">{{ Format::money($invoice->paidAmount()) }}</dd></div>
                    <div class="flex justify-between font-medium"><dt>{{ __('ui.balance') }}</dt><dd class="tabular-nums">{{ Format::money($metrics->balance) }}</dd></div>
                    <div class="flex justify-between"><dt>{{ __('ui.costs') }}</dt><dd class="tabular-nums">{{ Format::money($metrics->costTotal) }}</dd></div>
                    <div class="flex justify-between font-medium"><dt>{{ __('ui.profit') }}</dt><dd @class(['tabular-nums', 'text-red-700' => $metrics->netProfit < 0])>{{ Format::money($metrics->netProfit) }}</dd></div>
                    @if ($metrics->isPaid)
                        <div class="flex justify-between"><dt>{{ __('ui.invoices.days_to_pay') }}</dt><dd>{{ $metrics->daysToPay === null ? '—' : __('ui.days', ['count' => $metrics->daysToPay]) }}</dd></div>
                    @elseif ($metrics->delayDays !== null)
                        <div class="flex justify-between"><dt>{{ __('ui.delay') }}</dt><dd>{{ __('ui.days', ['count' => $metrics->delayDays]) }}</dd></div>
                    @endif
                </dl>
                <x-alerts :alerts="$alerts" />
            @endif
        </aside>
    </div>
    @endif
</div>
