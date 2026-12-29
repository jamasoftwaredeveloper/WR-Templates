@props(['column', 'label', 'sort', 'dir'])
<button type="button" class="inline-flex items-center gap-1 uppercase" wire:click="sortBy('{{ $column }}')" title="{{ __('ui.list.sort', ['column' => $label]) }}">
    {{ $label }}
    @if ($sort === $column)
        <span aria-hidden="true">{{ $dir === 'asc' ? '↑' : '↓' }}</span>
    @endif
</button>
