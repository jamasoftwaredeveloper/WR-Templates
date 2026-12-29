@props(['status' => null, 'color' => null, 'label' => null])
@if ($status || $label)
    <span class="chip"><span class="size-2 rounded-full" style="background-color: {{ \App\Support\Format::color($color ?? $status?->color) }}"></span>{{ $label ?? $status->name }}</span>
@else
    <span class="text-slate-400">—</span>
@endif
