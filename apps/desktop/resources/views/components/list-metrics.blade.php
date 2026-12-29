@props(['cards', 'selected' => '', 'idle' => true, 'label' => null])
<section @class(['grid grid-cols-2 gap-3', count($cards) >= 5 ? 'xl:grid-cols-5' : (count($cards) === 4 ? 'xl:grid-cols-4' : 'xl:grid-cols-3')]) aria-label="{{ $label ?? __('ui.list.metrics_label') }}">
    @foreach ($cards as $card)
        @php
            $key = $card[0];
            $active = $selected === $key || ($idle && $key === 'total' && $selected === '');
        @endphp
        <button type="button" wire:click="setMetric('{{ $key }}')" @class(['panel flex min-h-20 items-start gap-3 border-l-4 p-3 text-left hover:bg-gray-50', $card[3], 'ring-2 ring-accent/30' => $active])>
            <span class="mt-0.5 grid size-8 shrink-0 place-items-center rounded-lg bg-accent-soft text-accent"><x-icon :name="$card[2]" /></span>
            <span class="min-w-0">
                <span class="block text-xs font-medium text-gray-500">{{ $card[4] }}</span>
                <span class="mt-1 block text-2xl font-semibold tabular-nums">{{ $card[1] }}</span>
            </span>
        </button>
    @endforeach
</section>
