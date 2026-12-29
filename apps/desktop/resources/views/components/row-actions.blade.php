@props(['id', 'editable' => false, 'removable' => false, 'confirm' => null])
<div class="flex flex-wrap items-center justify-end gap-1 whitespace-nowrap">
    <button type="button" class="btn btn-sm" wire:click="view('{{ $id }}')">{{ __('ui.view') }}</button>
    @if ($editable)
        <button type="button" class="btn btn-sm" wire:click="edit('{{ $id }}')">{{ __('ui.edit') }}</button>
    @endif
    @if ($removable)
        <button type="button" class="btn btn-danger btn-sm" wire:click="delete('{{ $id }}')" wire:confirm="{{ $confirm ?? __('ui.confirm_delete') }}">{{ __('ui.delete') }}</button>
    @endif
</div>
