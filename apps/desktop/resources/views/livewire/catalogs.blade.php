@use('App\Forms\Schemas')
@use('App\Livewire\Catalogs')
@use('App\Support\Options')
@use('Wr\Core\Enums\StatusScope')
@use('Wr\Core\Sync\Entity')
@php
    $editable = $this->canWrite($entity);
    $writable = $editable && ! $viewing;
    $metricCards = [
        ['total', $metrics['total'], 'list', 'border-l-accent', __('ui.list.metrics.total')],
        ['active', $metrics['active'], 'chart', 'border-l-emerald-600', __('ui.list.metrics.active')],
        ['inactive', $metrics['inactive'], 'receipt', 'border-l-gray-400', __('ui.list.metrics.inactive')],
    ];
    $filterCount = collect([
        $state,
        $entity === Entity::Statuses ? $scope : '',
        $entity === Entity::Buildings ? $company : '',
    ])->filter()->count();
@endphp
<div>
    <x-header :title="__('ui.entities.'.$entity->value)" :subtitle="\App\Support\Navigation::label('catalogs')">
        @if ($editable)
            <button type="button" class="btn btn-primary" wire:click="create"><x-icon name="plus" />{{ __('ui.new') }}</button>
        @endif
    </x-header>
    <div class="flex flex-col gap-4 p-4 sm:p-6 lg:flex-row lg:gap-5">
        <nav class="flex gap-1 overflow-x-auto pb-1 lg:w-48 lg:shrink-0 lg:flex-col lg:space-y-0.5 lg:overflow-visible lg:pb-0" aria-label="{{ \App\Support\Navigation::label('catalogs') }}">
            @foreach (Schemas::catalogs() as $slug => $item)
                <a href="{{ route('catalogs', $slug) }}" wire:navigate @class(['shrink-0 rounded-lg px-3 py-1.5 whitespace-nowrap hover:bg-white', 'bg-white font-medium text-accent shadow-xs' => $slug === $catalog])>{{ __('ui.entities.'.$item->value) }}</a>
            @endforeach
        </nav>
        <section class="min-w-0 flex-1 space-y-3">
            <x-list-metrics :cards="$metricCards" :selected="$metric" :idle="$metric === '' && $tab === 'all'" />
            <x-list-tabs :tabs="Catalogs::TABS" :counts="$tabCounts" :selected="$tab" :idle="$metric === ''" />

            <x-list-toolbar :placeholder="__('ui.catalogs.search')" :filters-open="$filtersOpen" :columns-open="$columnsOpen" :filters-active="$filtersActive" :filter-count="$filterCount">
                <x-filter model="state" :label="__('ui.fields.status_id')" :options="['active' => __('ui.active'), 'inactive' => __('ui.inactive')]" :active="$state !== ''" class="sm:w-full sm:max-w-none" />
                @if ($entity === Entity::Statuses)
                    <x-filter model="scope" :label="__('ui.fields.scope')" :options="Options::enum(StatusScope::cases())" :active="$scope !== ''" class="sm:w-full sm:max-w-none" />
                @endif
                @if ($entity === Entity::Buildings)
                    <x-filter model="company" :label="__('ui.fields.company_id')" :options="$companies" :active="$company !== ''" class="sm:w-full sm:max-w-none" />
                @endif
                <x-slot:columns>
                    @if ($columnsOpen)
                        <x-list-columns :labels="$columnLabels" :columns="$columns" :locked="['name']" />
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
                                    <th @class(['col-'.$column, 'col-secondary' => in_array($column, $secondaryColumns, true)]) aria-sort="{{ $sort === $column ? ($dir === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                                        <x-list-sort :column="$column" :label="$columnLabels[$column]" :sort="$sort" :dir="$dir" />
                                    </th>
                                @endforeach
                                <th class="actions">{{ __('ui.actions') }}</th>
                            </tr>
                        </thead>
                        @forelse ($records as $record)
                            <tbody wire:key="row-{{ $record->id }}" x-data="{ open: false }">
                                <tr @class(['text-gray-400' => ! $record->is_active])>
                                    <td>
                                        <button type="button" class="btn btn-ghost btn-sm px-2" x-on:click="open = ! open" x-bind:aria-expanded="open.toString()" aria-label="{{ __('ui.list.expand') }}">
                                            <x-icon name="chevron" class="size-4" x-bind:class="open ? 'rotate-90' : ''" />
                                        </button>
                                    </td>
                                    @foreach ($columns as $column)
                                        <td @class(['col-'.$column, 'col-secondary' => in_array($column, $secondaryColumns, true)])>
                                            @if ($column === 'name')
                                                <button type="button" class="text-left hover:underline" wire:click="view('{{ $record->id }}')">
                                                    @if (in_array($entity, [Entity::Statuses, Entity::AlertRules], true))
                                                        <x-status :color="$record->color" :label="$record->name" />
                                                    @else
                                                        <span class="font-medium text-accent">{{ $record->name }}</span>
                                                    @endif
                                                </button>
                                            @elseif ($column === 'color')
                                                <span class="inline-flex items-center gap-2"><span class="size-3 rounded-full" style="background-color: {{ \App\Support\Format::color($record->color) }}"></span>{{ $record->color }}</span>
                                            @else
                                                {{ Catalogs::cellValue($record, $column, $entity) }}
                                            @endif
                                        </td>
                                    @endforeach
                                    <td class="actions"><x-row-actions :id="$record->id" :editable="$editable" :removable="$editable" :confirm="__('ui.confirm_retire')" /></td>
                                </tr>
                                <tr x-show="open" x-cloak>
                                    <td colspan="{{ count($columns) + 2 }}" class="bg-gray-50 px-4 py-4">
                                        @include('livewire.partials.catalog-details', ['record' => $record, 'entity' => $entity, 'columnLabels' => $columnLabels])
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
                    @forelse ($records as $record)
                        <article wire:key="card-{{ $record->id }}" class="panel p-3" x-data="{ open: false }">
                            <div class="flex items-start justify-between gap-2">
                                <button type="button" class="min-w-0 text-left" wire:click="view('{{ $record->id }}')">
                                    <div class="truncate font-medium text-accent">{{ $record->name }}</div>
                                    <div class="text-xs text-gray-500">{{ $record->is_active ? __('ui.is_active') : __('ui.is_inactive') }}</div>
                                </button>
                            </div>
                            <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                                <button type="button" class="btn btn-sm" x-on:click="open = ! open" x-bind:aria-expanded="open">{{ __('ui.list.details') }}</button>
                                <x-row-actions :id="$record->id" :editable="$editable" :removable="$editable" :confirm="__('ui.confirm_retire')" />
                            </div>
                            <div class="mt-3 border-t border-line pt-3" x-show="open" x-cloak>
                                @include('livewire.partials.catalog-details', ['record' => $record, 'entity' => $entity, 'columnLabels' => $columnLabels])
                            </div>
                        </article>
                    @empty
                        <div class="panel py-10 text-center text-slate-500">{{ __('ui.empty') }}</div>
                    @endforelse
                </div>
            </div>

            <x-pager :records="$records" />
        </section>
    </div>

    @if ($open)
        <x-modal :title="$editing ? ($viewing ? __('ui.view').' · '.$original['name'] : __('ui.edit').' · '.$original['name']) : __('ui.new').' · '.__('ui.entities.'.$entity->value)" width="max-w-xl">
            <form id="catalog-form" wire:submit="save" class="space-y-3">
                <x-fields :schema="$schema" :values="$form" :original="$original" :editing="(bool) $editing" :disabled="! $writable" />
            </form>
            @if ($building)
                <livewire:related entity="building_aliases" parent-key="building_id" :parent-id="$building->id" :readonly="$viewing" :key="'aliases-'.$building->id.'-'.($viewing ? 'view' : 'edit')" />
            @endif
            <x-slot:footer>
                <x-form-actions form-id="catalog-form" :editing="$editing" :editable="$editable" :removable="$editable" :viewing="$viewing" :confirm="__('ui.confirm_retire')" />
            </x-slot:footer>
        </x-modal>
    @endif
</div>
