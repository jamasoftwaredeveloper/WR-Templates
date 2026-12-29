@props(['placeholder', 'filtersOpen' => false, 'columnsOpen' => false, 'filtersActive' => false, 'filterCount' => 0, 'showFilters' => true, 'showColumns' => true, 'searchModel' => 'search', 'filtersProperty' => 'filtersOpen', 'clearAction' => 'clearFilters'])
<div class="panel space-y-3 p-3">
    <div class="flex flex-col gap-2 lg:flex-row lg:items-center">
        <label class="relative min-w-0 flex-1">
            <span class="sr-only">{{ __('ui.search') }}</span>
            <x-icon name="search" class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-gray-400" />
            <input type="search" wire:model.live.debounce.300ms="{{ $searchModel }}" class="input pl-8" placeholder="{{ $placeholder }}" aria-label="{{ __('ui.search') }}">
        </label>
        <div class="flex flex-wrap gap-2">
            @if ($showFilters)
                <button type="button" class="btn lg:hidden" wire:click="$toggle('{{ $filtersProperty }}')" aria-expanded="{{ $filtersOpen ? 'true' : 'false' }}">
                    <x-icon name="filter" />{{ __('ui.list.filters') }}
                    @if ($filterCount > 0)
                        <span class="rounded-full bg-accent px-1.5 text-[11px] text-white">{{ $filterCount }}</span>
                    @endif
                </button>
            @endif
            @if ($showColumns)
                <button type="button" class="btn" wire:click="$toggle('columnsOpen')" aria-expanded="{{ $columnsOpen ? 'true' : 'false' }}" aria-controls="list-columns">
                    <x-icon name="columns" />{{ __('ui.list.columns_setup') }}
                </button>
            @endif
            @if ($filtersActive)
                <button type="button" class="btn btn-ghost" wire:click="{{ $clearAction }}">{{ __('ui.clear') }}</button>
            @endif
        </div>
    </div>

    @if ($slot->isNotEmpty())
        <div @class(['grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-4', 'hidden lg:grid' => $showFilters && ! $filtersOpen])>
            {{ $slot }}
        </div>
    @endif

    {{ $columns ?? '' }}
</div>
