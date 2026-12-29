@use('App\Support\Format')
@use('Wr\Core\Sync\Entity')
@use('Wr\Core\Sync\Operation')
@php
    $editable = $this->canWrite(Entity::SheetRows);
    $removable = $this->canWrite(Entity::SheetRows, Operation::Delete);
    $writable = $editable && ! $viewing;
    $metricCards = [
        ['total', $metrics['total'], 'list', 'border-l-accent', __('ui.list.metrics.total')],
        ['paid', $metrics['paid'], 'cash', 'border-l-emerald-600', __('ui.list.metrics.paid')],
        ['pending', $metrics['pending'], 'receipt', 'border-l-amber-500', __('ui.list.metrics.pending')],
        ['progress', $metrics['progress'], 'briefcase', 'border-l-sky-600', __('ui.list.metrics.progress')],
        ['not_applicable', $metrics['not_applicable'], 'chart', 'border-l-gray-400', __('ui.list.metrics.not_applicable')],
    ];
    $filterCount = collect([$building, $status, $po])->filter()->count();
    $secondary = \App\Livewire\SheetRows::SECONDARY_COLUMNS;
@endphp
<div>
    <x-header :title="\App\Support\Navigation::label($sheet)" :subtitle="$template->label">
        <x-template-bar :template="$template" :can-rename="$canCreateTemplate" :renaming="$renamingTemplate" :can-delete="$canDeleteTemplate" />
        @include('livewire.partials.transfer', ['sheet' => $sheet])
        @if ($editable)
            <button type="button" class="btn btn-primary" wire:click="create"><x-icon name="plus" />{{ __('ui.rows.new') }}</button>
        @endif
    </x-header>
    <div class="page">
        <x-list-metrics :cards="$metricCards" :selected="$metric" :idle="$metric === '' && $tab === 'all'" />
        <x-list-tabs :tabs="\App\Livewire\SheetRows::TABS" :counts="$tabCounts" :selected="$tab" :idle="$metric === ''" />

        <x-list-toolbar :placeholder="__('ui.rows.search')" :filters-open="$filtersOpen" :columns-open="$columnsOpen" :filters-active="$filtersActive" :filter-count="$filterCount">
            <x-filter model="building" :label="__('ui.fields.building_id')" :options="$buildings" :active="$building !== ''" class="sm:w-full sm:max-w-none" />
            <x-filter model="status" :label="__('ui.fields.status_id')" :options="$statuses" :active="$status !== ''" class="sm:w-full sm:max-w-none" />
            <x-filter model="po" :label="__('ui.fields.po_status_id')" :options="$poStatuses" :active="$po !== ''" class="sm:w-full sm:max-w-none" />
            <x-slot:columns>
                @if ($columnsOpen)
                    <x-list-columns :labels="$columnLabels" :columns="$columns" :locked="\App\Livewire\SheetRows::LOCKED_COLUMNS" />
                @endif
            </x-slot:columns>
        </x-list-toolbar>

        @unless ($open) <x-errors /> @endunless

        <div class="relative">
            <div wire:loading class="absolute inset-0 z-10 flex items-center justify-center rounded-xl bg-white/70 text-sm font-medium text-gray-600" role="status">{{ __('ui.list.loading') }}</div>

            <div class="panel hidden md:block">
                <table class="table table-fit">
                    <thead>
                        <tr>
                            <th class="w-10"><span class="sr-only">{{ __('ui.list.details') }}</span></th>
                            @foreach ($columns as $column)
                                <th @class(['col-'.$column, 'col-secondary' => in_array($column, $secondary, true)]) aria-sort="{{ $sort === $column ? ($dir === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                                    <x-list-sort :column="$column" :label="$columnLabels[$column]" :sort="$sort" :dir="$dir" />
                                </th>
                            @endforeach
                            <th class="actions">{{ __('ui.actions') }}</th>
                        </tr>
                    </thead>
                    @forelse ($records as $row)
                        <tbody wire:key="row-{{ $row->id }}" x-data="{ open: false }">
                            <tr>
                                <td>
                                    <button type="button" class="btn btn-ghost btn-sm px-2" x-on:click="open = ! open" x-bind:aria-expanded="open.toString()" aria-label="{{ __('ui.list.expand') }}">
                                        <x-icon name="chevron" class="size-4" x-bind:class="open ? 'rotate-90' : ''" />
                                    </button>
                                </td>
                                @foreach ($columns as $column)
                                    <td @class(['col-'.$column, 'col-secondary' => in_array($column, $secondary, true), 'num' => in_array($column, ['subtotal', 'tax', 'total'], true)])>
                                        @switch($column)
                                            @case('building')
                                                <button type="button" class="text-left" wire:click="view('{{ $row->id }}')">
                                                    <div class="font-medium text-accent">{{ $row->building?->name ?? ($row->invoice_number ?: ($row->description ?: '—')) }}</div>
                                                    <div class="text-xs text-gray-500">{{ $row->invoice_number ?: '—' }} · {{ $row->serviceType?->name ?? '—' }}</div>
                                                </button>
                                                @break
                                            @case('status')
                                                <x-status :status="$row->status" />
                                                @break
                                            @case('service_type')
                                                {{ $row->serviceType?->name ?? '—' }}
                                                @break
                                            @case('description')
                                                <div class="max-w-48 truncate" title="{{ $row->description }}">{{ $row->description ?: '—' }}</div>
                                                @break
                                            @case('invoice')
                                                {{ $row->invoice_number ?: '—' }}
                                                @break
                                            @case('po_status')
                                                <x-status :status="$row->poStatus" />
                                                @break
                                            @case('po_number')
                                                {{ $row->po_number ?: '—' }}
                                                @break
                                            @case('submission')
                                                <span class="whitespace-nowrap">{{ Format::date($row->submission_date) }}</span>
                                                @break
                                            @case('subtotal')
                                                {{ $row->subtotal === null ? '—' : Format::money($row->subtotal) }}
                                                @break
                                            @case('tax')
                                                {{ $row->tax_value === null ? '—' : Format::money($row->tax_value) }}
                                                @break
                                            @case('total')
                                                {{ $row->total === null ? '—' : Format::money($row->total) }}
                                                @break
                                            @case('follow_up')
                                                <span class="whitespace-nowrap">{{ Format::date($row->follow_up_date) }}</span>
                                                @break
                                            @case('estimate')
                                                {{ $row->estimate_number ?: '—' }}
                                                @break
                                            @case('comment')
                                                <div class="max-w-40 truncate" title="{{ $row->comment }}">{{ $row->comment ?: '—' }}</div>
                                                @break
                                        @endswitch
                                    </td>
                                @endforeach
                                <td class="actions"><x-row-actions :id="$row->id" :editable="$editable" :removable="$removable" /></td>
                            </tr>
                            <tr x-show="open" x-cloak>
                                <td colspan="{{ count($columns) + 2 }}" class="bg-gray-50 px-4 py-4">
                                    @include('livewire.partials.sheet-row-details', ['row' => $row])
                                </td>
                            </tr>
                        </tbody>
                    @empty
                        <tbody>
                            <tr><td colspan="{{ count($columns) + 2 }}" class="py-10 text-center text-slate-500">{{ __('ui.empty') }}</td></tr>
                        </tbody>
                    @endforelse
                </table>
            </div>

            <div class="space-y-3 md:hidden">
                @forelse ($records as $row)
                    <article wire:key="card-{{ $row->id }}" class="panel p-3" x-data="{ open: false }">
                        <div class="flex items-start justify-between gap-2">
                            <button type="button" class="min-w-0 text-left" wire:click="view('{{ $row->id }}')">
                                <div class="truncate font-medium text-accent">{{ $row->building?->name ?? ($row->invoice_number ?: ($row->description ?: '—')) }}</div>
                                <div class="text-xs text-gray-500">{{ $row->invoice_number ?: '—' }} · {{ $row->serviceType?->name ?? '—' }}</div>
                            </button>
                            <x-status :status="$row->status" />
                        </div>
                        <div class="mt-2 grid grid-cols-2 gap-2 text-xs text-gray-500">
                            <div>{{ __('ui.fields.total') }}: {{ $row->total === null ? '—' : Format::money($row->total) }}</div>
                            <div>{{ __('ui.fields.submission_date') }}: {{ Format::date($row->submission_date) }}</div>
                        </div>
                        <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                            <button type="button" class="btn btn-sm" x-on:click="open = ! open" x-bind:aria-expanded="open">{{ __('ui.list.details') }}</button>
                            <x-row-actions :id="$row->id" :editable="$editable" :removable="$removable" />
                        </div>
                        <div class="mt-3 border-t border-line pt-3" x-show="open" x-cloak>
                            @include('livewire.partials.sheet-row-details', ['row' => $row])
                        </div>
                    </article>
                @empty
                    <div class="panel py-10 text-center text-slate-500">{{ __('ui.empty') }}</div>
                @endforelse
            </div>
        </div>

        <x-pager :records="$records" />
    </div>

    @if ($open)
        <x-modal :title="$record ? ($viewing ? __('ui.rows.view') : __('ui.rows.edit')) : __('ui.rows.new')" width="max-w-3xl">
            <form id="sheet-row-form" wire:submit="save" class="space-y-3">
                <x-fields :schema="$schema" :values="$form" :original="$original" :editing="(bool) $editing" :disabled="! $writable" />
            </form>
            @if ($record)
                <dl class="grid grid-cols-1 gap-2 text-sm sm:grid-cols-2">
                    <div class="flex justify-between gap-3"><dt>{{ __('ui.fields.tax_value') }}</dt><dd class="tabular-nums">{{ $record->tax_value === null ? '—' : Format::money($record->tax_value) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt>{{ __('ui.fields.total') }}</dt><dd class="tabular-nums">{{ $record->total === null ? '—' : Format::money($record->total) }}</dd></div>
                </dl>
            @endif
            <x-slot:footer>
                <x-form-actions form-id="sheet-row-form" :editing="$editing" :editable="$editable" :removable="$removable" :viewing="$viewing" />
            </x-slot:footer>
        </x-modal>
    @endif
</div>
