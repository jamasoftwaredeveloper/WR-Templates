@props(['name', 'model' => null, 'type' => 'text', 'options' => null, 'required' => false, 'live' => false, 'label' => null, 'empty' => null])
@php
    $model ??= 'form.'.$name;
    $wire = 'wire:model'.($live === true ? '.live' : ($live ? '.'.$live : ''));
    $id = 'x-'.str_replace('.', '-', $model);
@endphp
<div {{ $attributes->only('class') }}>
    @if ($type === 'checkbox')
        <label class="inline-flex items-center gap-2 pt-5">
            <input type="checkbox" id="{{ $id }}" {{ $wire }}="{{ $model }}" class="size-4 accent-accent">{{ $label ?? __('ui.fields.'.$name) }}
        </label>
    @else
        <label for="{{ $id }}" class="label">{{ $label ?? __('ui.fields.'.$name) }}@if ($required) <span class="text-red-500">*</span>@endif</label>
        @if ($options !== null)
            <select id="{{ $id }}" {{ $wire }}="{{ $model }}" class="input" {{ $attributes->except('class') }}>
                @if ($empty !== false)
                    <option value="">{{ $empty ?? ($required ? __('ui.select') : __('ui.none')) }}</option>
                @endif
                @foreach ($options as $value => $text)
                    <option value="{{ $value }}">{{ $text }}</option>
                @endforeach
            </select>
        @elseif ($type === 'textarea')
            <textarea id="{{ $id }}" {{ $wire }}="{{ $model }}" rows="2" class="input" {{ $attributes->except('class') }}></textarea>
        @else
            <input id="{{ $id }}" type="{{ $type }}" {{ $wire }}="{{ $model }}" class="input" {{ $attributes->except('class') }}>
        @endif
    @endif
    @error($model) <p class="error">{{ $message }}</p> @enderror
</div>
