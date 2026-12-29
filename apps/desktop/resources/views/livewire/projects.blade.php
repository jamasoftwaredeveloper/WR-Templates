@use('App\Support\Format')
@use('Wr\Core\Sync\Entity')
@use('Wr\Core\Sync\Operation')
@php
    $editable = $this->canWrite(Entity::Projects);
    $removable = $this->canWrite(Entity::Projects, Operation::Delete);
    $writable = $editable && ! $viewing;
    $number = fn ($p) => '#'.($p->item_number ?? __('ui.provisional'));
    $metricCards = [
        ['total', $metrics['total'], 'list', 'border-l-accent'],
        ['paid', $metrics['paid'], 'cash', 'border-l-emerald-600'],
        ['pending', $metrics['pending'], 'receipt', 'border-l-amber-500'],
        ['progress', $metrics['progress'], 'briefcase', 'border-l-sky-600'],
        ['completed', $metrics['completed'], 'chart', 'border-l-emerald-700'],
    ];
@endphp
<div>
    <x-header :title="\App\Support\Navigation::label('projects')" :subtitle="$template->label">
        <x-template-bar :template="$template" :can-rename="$canCreateTemplate" :renaming="$renamingTemplate" :can-delete="$canDeleteTemplate" />
        @include('livewire.partials.transfer', ['sheet' => 'projects'])
        @if ($editable)
            <button type="button" class="btn btn-primary" wire:click="create"><x-icon name="plus" />{{ __('ui.projects.new') }}</button>
        @endif
    </x-header>
    <div class="page">
        <section class="grid grid-cols-2 gap-3 xl:grid-cols-5" aria-label="{{ __('ui.projects.metrics_label') }}">
            @foreach ($metricCards as [$key, $value, $icon, $accent])
                <button type="button" wire:click="setMetric('{{ $key }}')" @class(['panel flex min-h-20 items-start gap-3 border-l-4 p-3 text-left hover:bg-gray-50', $accent, 'ring-2 ring-accent/30' => $metric === $key || ($key === 'total' && $metric === '' && $tab === 'all')])>
                    <span class="mt-0.5 grid size-8 shrink-0 place-items-center rounded-lg bg-accent-soft text-accent"><x-icon :name="$icon" /></span>
                    <span class="min-w-0">
                        <span class="block text-xs font-medium text-gray-500">{{ __('ui.projects.metrics.'.$key) }}</span>
                        <span class="mt-1 block text-2xl font-semibold tabular-nums">{{ $value }}</span>
                    </span>
                </button>
            @endforeach
        </section>

        <div class="flex flex-wrap gap-1" role="tablist" aria-label="{{ __('ui.projects.tabs_label') }}">
            @foreach (['all', 'active', 'pending', 'completed'] as $item)
                <button type="button" role="tab" wire:click="setTab('{{ $item }}')" aria-selected="{{ $tab === $item && $metric === '' ? 'true' : 'false' }}" @class(['rounded-lg px-3 py-1.5 text-sm font-medium', 'bg-accent text-white' => $tab === $item && $metric === '', 'bg-white text-gray-600 ring-1 ring-line hover:bg-gray-50' => ! ($tab === $item && $metric === '')])>
                    {{ __('ui.projects.tabs.'.$item) }}
                    <span class="tabular-nums opacity-80">{{ $tabCounts[$item] }}</span>
                </button>
            @endforeach
        </div>

        <div class="panel space-y-3 p-3">
            <div class="flex flex-col gap-2 lg:flex-row lg:items-center">
                <label class="relative min-w-0 flex-1">
                    <span class="sr-only">{{ __('ui.search') }}</span>
                    <x-icon name="search" class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-gray-400" />
                    <input type="search" wire:model.live.debounce.300ms="search" class="input pl-8" placeholder="{{ __('ui.projects.search') }}" aria-label="{{ __('ui.search') }}">
                </label>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="btn lg:hidden" wire:click="$toggle('filtersOpen')" aria-expanded="{{ $filtersOpen ? 'true' : 'false' }}">
                        <x-icon name="filter" />{{ __('ui.projects.filters') }}
                        @if ($company || $building || $status || $payment)
                            <span class="rounded-full bg-accent px-1.5 text-[11px] text-white">{{ collect([$company, $building, $status, $payment])->filter()->count() }}</span>
                        @endif
                    </button>
                    <button type="button" class="btn" wire:click="$toggle('columnsOpen')" aria-expanded="{{ $columnsOpen ? 'true' : 'false' }}" aria-controls="project-columns">
                        <x-icon name="columns" />{{ __('ui.projects.columns_setup') }}
                    </button>
                    @if ($filtersActive)
                        <button type="button" class="btn btn-ghost" wire:click="clearFilters">{{ __('ui.clear') }}</button>
                    @endif
                </div>
            </div>

            <div @class(['grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-4', 'hidden lg:grid' => ! $filtersOpen])>
                <x-filter model="company" :label="__('ui.fields.company_id')" :options="$companies" :active="$company !== ''" class="sm:w-full sm:max-w-none" />
                <x-filter model="building" :label="__('ui.fields.building_id')" :options="$buildings" :active="$building !== ''" class="sm:w-full sm:max-w-none" />
                <x-filter model="status" :label="__('ui.fields.project_status_id')" :options="$statuses" :active="$status !== ''" class="sm:w-full sm:max-w-none" />
                <x-filter model="payment" :label="__('ui.fields.payment_status_id')" :options="$payments" :active="$payment !== ''" class="sm:w-full sm:max-w-none" />
            </div>

            @if ($columnsOpen)
            <div id="project-columns" class="rounded-lg border border-line bg-gray-50 p-3">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <div class="text-xs font-semibold tracking-wide text-gray-500 uppercase">{{ __('ui.projects.columns_setup') }}</div>
                    <button type="button" class="btn btn-ghost btn-sm" wire:click="resetColumns">{{ __('ui.projects.reset_columns') }}</button>
                </div>
                <ul class="space-y-1">
                    @foreach ($columnLabels as $key => $label)
                        <li class="flex items-center gap-2 rounded-md bg-white px-2 py-1.5" wire:key="col-{{ $key }}-{{ in_array($key, $columns, true) ? '1' : '0' }}-{{ array_search($key, $columns, true) }}">
                            <label class="flex min-w-0 flex-1 items-center gap-2">
                                <input type="checkbox" class="size-4 accent-accent" wire:click="toggleColumn('{{ $key }}')" @checked(in_array($key, $columns, true)) @disabled(in_array($key, \App\Livewire\Projects::LOCKED_COLUMNS, true))>
                                <span class="truncate">{{ $label }}</span>
                            </label>
                            @if (in_array($key, $columns, true))
                                <button type="button" class="btn btn-ghost btn-sm px-2" wire:click="moveColumn('{{ $key }}', -1)" aria-label="{{ __('ui.projects.move_up', ['column' => $label]) }}">↑</button>
                                <button type="button" class="btn btn-ghost btn-sm px-2" wire:click="moveColumn('{{ $key }}', 1)" aria-label="{{ __('ui.projects.move_down', ['column' => $label]) }}">↓</button>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
            @endif
        </div>

        @unless ($open) <x-errors /> @endunless

        <div class="relative">
            <div wire:loading class="absolute inset-0 z-10 flex items-center justify-center rounded-xl bg-white/70 text-sm font-medium text-gray-600" role="status">{{ __('ui.projects.loading') }}</div>

            <div class="panel hidden md:block">
                <div>
                    <table class="table table-fit">
                        <thead>
                            <tr>
                                <th class="w-10"><span class="sr-only">{{ __('ui.projects.details') }}</span></th>
                                @foreach ($columns as $column)
                                    <th class="col-{{ $column }}" aria-sort="{{ $sort === $column ? ($dir === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                                        <button type="button" class="inline-flex items-center gap-1 uppercase" wire:click="sortBy('{{ $column }}')" title="{{ __('ui.projects.sort', ['column' => $columnLabels[$column]]) }}">
                                            {{ $columnLabels[$column] }}
                                            @if ($sort === $column)
                                                <span aria-hidden="true">{{ $dir === 'asc' ? '↑' : '↓' }}</span>
                                            @endif
                                        </button>
                                    </th>
                                @endforeach
                                <th class="actions">{{ __('ui.actions') }}</th>
                            </tr>
                        </thead>
                        @forelse ($records as $row)
                            <tbody wire:key="row-{{ $row->id }}" x-data="{ open: false }">
                                <tr>
                                    <td>
                                        <button type="button" class="btn btn-ghost btn-sm px-2" x-on:click="open = ! open" x-bind:aria-expanded="open.toString()" aria-label="{{ __('ui.projects.expand') }}">
                                            <x-icon name="chevron" class="size-4" x-bind:class="open ? 'rotate-90' : ''" />
                                        </button>
                                    </td>
                                    @foreach ($columns as $column)
                                        <td @class(['col-'.$column, 'num' => in_array($column, ['subtotal', 'tax', 'total', 'net'], true)])>
                                            @switch($column)
                                                @case('building')
                                                    <button type="button" class="text-left" wire:click="view('{{ $row->id }}')">
                                                        <div class="font-medium text-accent">{{ $row->building?->name ?? $number($row) }}</div>
                                                        <div class="text-xs text-gray-500">{{ $number($row) }} · {{ $row->company?->name ?? '—' }}</div>
                                                    </button>
                                                    @break
                                                @case('status')
                                                    @if ($editable)
                                                        <div class="flex items-center gap-1.5">
                                                            <span class="size-2 shrink-0 rounded-full" style="background-color: {{ Format::color($row->status?->color) }}"></span>
                                                            <select class="min-w-0 max-w-40 rounded border border-transparent bg-transparent py-0.5 text-sm hover:border-line" aria-label="{{ __('ui.fields.project_status_id') }}"
                                                                    wire:change="changeStatus('{{ $row->id }}', $event.target.value)">
                                                                @foreach ($statuses + [$row->status_id => $row->status?->name] as $value => $text)
                                                                    <option value="{{ $value }}" @selected($value === $row->status_id)>{{ $text }}</option>
                                                                @endforeach
                                                            </select>
                                                        </div>
                                                    @else
                                                        <x-status :status="$row->status" />
                                                    @endif
                                                    @break
                                                @case('payment')
                                                    <x-status :status="$row->paymentStatus" />
                                                    @break
                                                @case('project_type')
                                                    {{ $row->projectType?->name ?? '—' }}
                                                    @break
                                                @case('service_type')
                                                    {{ $row->serviceType?->name ?? '—' }}
                                                    @break
                                                @case('estimate')
                                                    {{ $row->estimate_number ?: '—' }}
                                                    @break
                                                @case('start')
                                                    <span class="whitespace-nowrap">{{ Format::date($row->start_date) }}</span>
                                                    @break
                                                @case('end')
                                                    <span class="whitespace-nowrap">{{ Format::date($row->end_date) }}</span>
                                                    @break
                                                @case('description')
                                                    <div class="max-w-48 truncate" title="{{ $row->description }}">{{ $row->description ?: '—' }}</div>
                                                    @break
                                                @case('invoice')
                                                    {{ $row->invoice_number ?: '—' }}
                                                    @break
                                                @case('billing')
                                                    <span class="whitespace-nowrap">{{ Format::date($row->billing_date) }}</span>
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
                                                @case('net')
                                                    <span @class(['font-medium text-red-700' => $row->net_income !== null && $row->net_income < 0])>{{ $row->net_income === null ? '—' : Format::money($row->net_income) }}</span>
                                                    @break
                                                @case('payment_date')
                                                    <span class="whitespace-nowrap">{{ Format::date($row->payment_date) }}</span>
                                                    @break
                                            @endswitch
                                        </td>
                                    @endforeach
                                    <td class="actions"><x-row-actions :id="$row->id" :editable="$editable" :removable="$removable" /></td>
                                </tr>
                                <tr x-show="open" x-cloak>
                                    <td colspan="{{ count($columns) + 2 }}" class="bg-gray-50 px-4 py-4">
                                        @include('livewire.partials.project-details', ['row' => $row, 'alerts' => $alerts])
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
            </div>

            <div class="space-y-3 md:hidden">
                @forelse ($records as $row)
                    <article wire:key="card-{{ $row->id }}" class="panel p-3" x-data="{ open: false }">
                        <div class="flex items-start justify-between gap-2">
                            <button type="button" class="min-w-0 text-left" wire:click="view('{{ $row->id }}')">
                                <div class="truncate font-medium text-accent">{{ $row->building?->name ?? $number($row) }}</div>
                                <div class="text-xs text-gray-500">{{ $number($row) }} · {{ $row->company?->name ?? '—' }}</div>
                            </button>
                            <x-status :status="$row->status" />
                        </div>
                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            <span class="text-xs text-gray-500">{{ __('ui.fields.payment_status_id') }}</span>
                            <x-status :status="$row->paymentStatus" />
                            @if ($row->estimate_number)
                                <span class="text-xs text-gray-500">{{ __('ui.fields.estimate_number') }} {{ $row->estimate_number }}</span>
                            @endif
                        </div>
                        <div class="mt-2 grid grid-cols-2 gap-2 text-xs text-gray-500">
                            <div>{{ __('ui.fields.start_date') }}: {{ Format::date($row->start_date) }}</div>
                            <div>{{ __('ui.fields.end_date') }}: {{ Format::date($row->end_date) }}</div>
                        </div>
                        <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                            <button type="button" class="btn btn-sm" x-on:click="open = ! open" x-bind:aria-expanded="open">{{ __('ui.projects.details') }}</button>
                            <x-row-actions :id="$row->id" :editable="$editable" :removable="$removable" />
                        </div>
                        <div class="mt-3 border-t border-line pt-3" x-show="open" x-cloak>
                            @include('livewire.partials.project-details', ['row' => $row, 'alerts' => $alerts])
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
        <x-modal :title="$project ? ($viewing ? __('ui.projects.view', ['number' => $number($project)]) : __('ui.projects.edit', ['number' => $number($project)])) : __('ui.projects.new')" width="max-w-3xl">
            <form id="project-form" wire:submit="save" class="space-y-3">
                <x-fields :schema="$schema" :values="$form" :original="$original" :editing="(bool) $editing" :disabled="! $writable" />
            </form>
            @if ($project)
                <dl class="grid grid-cols-1 gap-2 text-sm sm:grid-cols-3">
                    <div class="flex justify-between gap-3"><dt>{{ __('ui.fields.tax_value') }}</dt><dd class="tabular-nums">{{ $project->tax_value === null ? '—' : Format::money($project->tax_value) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt>{{ __('ui.fields.total') }}</dt><dd class="tabular-nums">{{ $project->total === null ? '—' : Format::money($project->total) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt>{{ __('ui.fields.net_income') }}</dt><dd class="tabular-nums">{{ $project->net_income === null ? '—' : Format::money($project->net_income) }}</dd></div>
                </dl>
            @endif
            <x-slot:footer>
                <x-form-actions form-id="project-form" :editing="$editing" :editable="$editable" :removable="$removable" :viewing="$viewing" />
            </x-slot:footer>
        </x-modal>
    @endif
</div>
