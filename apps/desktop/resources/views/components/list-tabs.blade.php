@props(['tabs', 'counts', 'selected', 'idle' => true, 'label' => null, 'labels' => 'ui.list.tabs'])
<div class="flex flex-wrap gap-1" role="tablist" aria-label="{{ $label ?? __('ui.list.tabs_label') }}">
    @foreach ($tabs as $item)
        @php $active = $selected === $item && $idle; @endphp
        <button type="button" role="tab" wire:click="setTab('{{ $item }}')" aria-selected="{{ $active ? 'true' : 'false' }}" @class(['rounded-lg px-3 py-1.5 text-sm font-medium', 'bg-accent text-white' => $active, 'bg-white text-gray-600 ring-1 ring-line hover:bg-gray-50' => ! $active])>
            {{ __($labels.'.'.$item) }}
            <span class="tabular-nums opacity-80">{{ $counts[$item] }}</span>
        </button>
    @endforeach
</div>
