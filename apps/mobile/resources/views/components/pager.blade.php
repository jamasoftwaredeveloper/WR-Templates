@props(['records'])
<div class="flex flex-wrap items-center justify-between gap-2 px-1 py-2 text-xs text-gray-500">
    <span>{{ trans_choice('ui.results', $records->total()) }}</span>
    @if ($records->hasPages())
        <div class="flex items-center gap-2">
            <button type="button" class="btn btn-sm" wire:click="previousPage" @disabled($records->onFirstPage())>{{ __('ui.previous') }}</button>
            <span>{{ __('ui.page_of', ['page' => $records->currentPage(), 'last' => $records->lastPage()]) }}</span>
            <button type="button" class="btn btn-sm" wire:click="nextPage" @disabled(! $records->hasMorePages())>{{ __('ui.next') }}</button>
        </div>
    @endif
</div>
