@props(['schema', 'values', 'original' => [], 'editing' => false, 'disabled' => false])
@php $known = collect($schema->fields)->pluck('name')->map(fn ($name) => 'form.'.$name)->all(); @endphp
<x-errors :except="$known" />
<fieldset class="grid grid-cols-1 gap-x-4 gap-y-3 sm:grid-cols-2" @disabled($disabled)>
    @foreach ($schema->fields as $field)
        @continue(! $schema->visible($field, $values))
        @php
            $name = $field['name'];
            $label = $field['label'] ?? $name;
            $model = 'form.'.$name;
            $wire = 'wire:model'.(($field['live'] ?? false) ? '.live' : '');
            $id = 'f-'.$schema->entity->value.'-'.$name;
            $locked = $editing && ($field['locked'] ?? false);
        @endphp
        <div wire:key="{{ $id }}" @class(['sm:col-span-2' => $field['wide'] ?? false, 'self-end' => $field['type'] === 'checkbox'])>
            @if ($field['type'] === 'checkbox')
                <label class="inline-flex items-center gap-2 py-1.5">
                    <input type="checkbox" id="{{ $id }}" {{ $wire }}="{{ $model }}" class="size-4 accent-accent">
                    {{ __('ui.fields.'.$label) }}
                </label>
            @else
                <label for="{{ $id }}" class="label">{{ __('ui.fields.'.$label) }}@if ($field['required'] ?? false) <span class="text-red-500">*</span>@endif</label>
                @switch($field['type'])
                    @case('select')
                        <select id="{{ $id }}" {{ $wire }}="{{ $model }}" class="input" @disabled($locked)>
                            <option value="">{{ ($field['required'] ?? false) ? __('ui.select') : __('ui.none') }}</option>
                            @foreach ($schema->options($field, $values, $editing ? $original : []) as $value => $text)
                                <option value="{{ $value }}">{{ $text }}</option>
                            @endforeach
                        </select>
                        @break
                    @case('textarea')
                        <textarea id="{{ $id }}" {{ $wire }}="{{ $model }}" rows="3" class="input"></textarea>
                        @break
                    @case('multi')
                        <div id="{{ $id }}" class="flex flex-wrap gap-3 rounded-md border border-line p-2.5">
                            @forelse ($schema->options($field, $values, $editing ? $original : []) as $value => $text)
                                <label class="inline-flex items-center gap-1.5"><input type="checkbox" value="{{ $value }}" wire:model="{{ $model }}" class="size-4 accent-accent">{{ $text }}</label>
                            @empty
                                <span class="text-slate-400">{{ __('ui.empty') }}</span>
                            @endforelse
                        </div>
                        @break
                    @case('color')
                        <input type="color" id="{{ $id }}" {{ $wire }}="{{ $model }}" class="h-8 w-16 rounded border border-slate-300 bg-white p-0.5">
                        @break
                    @default
                        <input id="{{ $id }}" {{ $wire }}="{{ $model }}" class="input @if(in_array($field['type'], ['money', 'percent'], true)) text-right tabular-nums @endif"
                               type="{{ match ($field['type']) { 'date' => 'date', 'number' => 'number', default => 'text' } }}"
                               @if (in_array($field['type'], ['money', 'percent'], true)) inputmode="decimal" placeholder="0.00" @endif
                               @if ($field['type'] === 'number') min="0" step="1" @endif>
                @endswitch
            @endif
            @error($model) <p class="error">{{ $message }}</p> @enderror
            @error($model.'.*') <p class="error">{{ $message }}</p> @enderror
        </div>
    @endforeach
</fieldset>
