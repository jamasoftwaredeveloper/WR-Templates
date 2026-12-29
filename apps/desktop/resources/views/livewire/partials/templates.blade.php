@php
    $filterCount = collect([$templateYearFilter])->filter()->count();
    $emptyMessage = $templateTotal === 0 ? __('ui.templates.empty') : __('ui.templates.empty_filtered');
@endphp
<div>
    <x-header :title="\App\Support\Navigation::label($sheet)" :subtitle="__('ui.templates.pick')">
        @include('livewire.partials.transfer', ['sheet' => $sheet])
    </x-header>
    <div class="page">
        <x-errors />

        @if ($canCreateTemplate)
            <form wire:submit="createTemplate" class="panel grid grid-cols-1 items-end gap-3 p-4 sm:grid-cols-[8rem_1fr_auto]">
                <label class="block">
                    <span class="mb-1 block text-xs text-slate-500">{{ __('ui.templates.year') }}</span>
                    <input type="number" wire:model="templateYear" class="input" min="2000" max="2100" required>
                </label>
                <label class="block">
                    <span class="mb-1 block text-xs text-slate-500">{{ __('ui.templates.name') }}</span>
                    <input type="text" wire:model="templateLabel" class="input" maxlength="80" placeholder="{{ \App\Support\Navigation::label($sheet) }} {{ $templateYear }}">
                </label>
                <button type="submit" class="btn btn-primary">{{ __('ui.templates.create') }}</button>
            </form>
        @endif

        @if ($templateTotal > 0)
            <x-list-toolbar
                :placeholder="__('ui.templates.search')"
                search-model="templateSearch"
                :filters-open="$templateFiltersOpen"
                filters-property="templateFiltersOpen"
                :show-columns="false"
                :filters-active="$templateFiltersActive"
                :filter-count="$filterCount"
                clear-action="clearTemplateFilters"
            >
                <x-filter model="templateYearFilter" :label="__('ui.templates.year')" :options="$templateYears" :active="$templateYearFilter !== ''" class="sm:w-full sm:max-w-none" />
            </x-list-toolbar>
        @endif

        <div class="relative">
            <div wire:loading class="absolute inset-0 z-10 flex items-center justify-center rounded-xl bg-white/70 text-sm font-medium text-gray-600" role="status">{{ __('ui.list.loading') }}</div>

            <div class="panel hidden md:block">
                <table class="table table-fit">
                    <thead>
                        <tr>
                            <th>{{ __('ui.templates.name') }}</th>
                            <th>{{ __('ui.templates.year') }}</th>
                            <th class="actions">{{ __('ui.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($templates as $item)
                            <tr wire:key="template-{{ $item->id }}">
                                <td>
                                    <button type="button" class="font-medium text-accent" wire:click="openTemplate('{{ $item->id }}')">{{ $item->label }}</button>
                                </td>
                                <td class="tabular-nums">{{ $item->year }}</td>
                                <td class="actions">
                                    <div class="flex flex-wrap items-center justify-end gap-1 whitespace-nowrap">
                                        <button type="button" class="btn btn-sm" wire:click="openTemplate('{{ $item->id }}')">{{ __('ui.view') }}</button>
                                        @if ($canCreateTemplate)
                                            <button type="button" class="btn btn-sm" wire:click="openTemplate('{{ $item->id }}')">{{ __('ui.edit') }}</button>
                                        @endif
                                        @if ($canDeleteTemplate)
                                            <button type="button" class="btn btn-danger btn-sm" wire:click="deleteTemplate('{{ $item->id }}')" wire:confirm="{{ __('ui.templates.confirm_delete') }}">{{ __('ui.delete') }}</button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="py-10 text-center text-slate-500">{{ $emptyMessage }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="space-y-3 md:hidden">
                @forelse ($templates as $item)
                    <article wire:key="template-card-{{ $item->id }}" class="panel p-3">
                        <button type="button" class="min-w-0 text-left" wire:click="openTemplate('{{ $item->id }}')">
                            <div class="truncate font-medium text-accent">{{ $item->label }}</div>
                            <div class="text-xs text-gray-500">{{ $item->year }}</div>
                        </button>
                        <div class="mt-3 flex flex-wrap items-center justify-end gap-1">
                            <button type="button" class="btn btn-sm" wire:click="openTemplate('{{ $item->id }}')">{{ __('ui.view') }}</button>
                            @if ($canCreateTemplate)
                                <button type="button" class="btn btn-sm" wire:click="openTemplate('{{ $item->id }}')">{{ __('ui.edit') }}</button>
                            @endif
                            @if ($canDeleteTemplate)
                                <button type="button" class="btn btn-danger btn-sm" wire:click="deleteTemplate('{{ $item->id }}')" wire:confirm="{{ __('ui.templates.confirm_delete') }}">{{ __('ui.delete') }}</button>
                            @endif
                        </div>
                    </article>
                @empty
                    <div class="panel py-10 text-center text-slate-500">{{ $emptyMessage }}</div>
                @endforelse
            </div>
        </div>

        <x-pager :records="$templates" />
    </div>
</div>
