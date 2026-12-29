@props(['model', 'label', 'options', 'active' => false])
<select wire:model.live="{{ $model }}" {{ $attributes->class(['input w-full sm:w-auto sm:max-w-52', 'border-accent bg-accent-soft' => $active]) }} aria-label="{{ $label }}">
    <option value="">{{ $label }}: {{ __('ui.all') }}</option>
    @foreach ($options as $value => $text)
        <option value="{{ $value }}">{{ $text }}</option>
    @endforeach
</select>
