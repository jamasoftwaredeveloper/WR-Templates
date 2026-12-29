@props(['months', 'peak', 'selected' => ''])
@php
    $series = [
        'billed' => ['bg-accent/35', __('ui.dashboard.billed')],
        'collected' => ['bg-emerald-600', __('ui.dashboard.collected')],
        'profit' => ['bg-amber-500', __('ui.profit')],
    ];
@endphp
<div {{ $attributes }}>
    <div class="mb-3 flex flex-wrap gap-3 text-xs text-slate-500">
        @foreach ($series as [$color, $label])
            <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm {{ $color }}"></span>{{ $label }}</span>
        @endforeach
    </div>
    <div class="flex h-56 items-end gap-1 overflow-x-auto pb-1 sm:gap-2" role="img" aria-label="{{ __('ui.dashboard.monthly') }}">
        @foreach ($months as $key => $values)
            @php
                $month = substr((string) $key, 5, 2);
                $active = $selected === $month;
            @endphp
            <button type="button" wire:click="selectMonth('{{ $month }}')" @class(['flex min-w-11 flex-1 flex-col items-center gap-1 rounded-lg px-0.5 py-1 hover:bg-slate-50', 'bg-accent-soft' => $active]) aria-pressed="{{ $active ? 'true' : 'false' }}" aria-label="{{ $values['label'] }}">
                <span class="flex h-40 items-end gap-0.5 border-b border-line">
                    @foreach ($series as $field => [$color])
                        @php
                            $amount = (int) $values[$field];
                            $height = $amount === 0 ? 0 : max(6, (int) round(abs($amount) / max(1, $peak) * 100));
                        @endphp
                        <span class="w-2 rounded-t sm:w-2.5 {{ $field === 'profit' && $amount < 0 ? 'bg-red-500' : $color }}" style="height: {{ $height }}%" title="{{ $values['label'] }} · {{ \App\Support\Format::money($amount) }}"></span>
                    @endforeach
                </span>
                <span class="text-[11px] capitalize text-slate-500">{{ $values['label'] }}</span>
            </button>
        @endforeach
    </div>
</div>
