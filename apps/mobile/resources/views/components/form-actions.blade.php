@props(['formId', 'editing' => null, 'editable' => true, 'removable' => false, 'confirm' => null, 'viewing' => false])
<div>
    @if ($editing && $removable && ! $viewing)
        <button type="button" class="btn btn-danger" wire:click="delete('{{ $editing }}')" wire:confirm="{{ $confirm ?? __('ui.confirm_delete') }}">{{ __('ui.delete') }}</button>
    @endif
</div>
<div class="ml-auto flex flex-wrap justify-end gap-2">
    <button type="button" class="btn" wire:click="close">{{ $editable && ! $viewing ? __('ui.cancel') : __('ui.close') }}</button>
    @if ($viewing && $editable && $editing)
        <button type="button" class="btn btn-primary" wire:click="edit('{{ $editing }}')">{{ __('ui.edit') }}</button>
    @elseif ($editable && ! $viewing)
        <button type="submit" form="{{ $formId }}" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">{{ __('ui.save') }}</button>
    @endif
</div>
