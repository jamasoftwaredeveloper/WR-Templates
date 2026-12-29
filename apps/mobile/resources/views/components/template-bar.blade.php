@props(['template', 'canRename' => false, 'renaming' => false, 'canDelete' => false])
<div class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
    <span class="rounded-lg bg-accent-soft px-2 py-1 text-xs font-semibold text-accent">{{ $template->label }}</span>
    @if ($canRename)
        @if ($renaming)
            <form wire:submit="saveTemplateName" class="flex min-w-0 flex-1 flex-wrap items-center gap-1 sm:flex-none">
                <input type="text" wire:model="templateLabel" class="input min-w-0 flex-1 py-1.5 sm:w-48 sm:flex-none" maxlength="80">
                <button type="submit" class="btn">{{ __('ui.save') }}</button>
            </form>
        @else
            <button type="button" class="btn" wire:click="startRenameTemplate">{{ __('ui.templates.rename') }}</button>
        @endif
    @endif
    <button type="button" class="btn" wire:click="leaveTemplate">{{ __('ui.templates.switch') }}</button>
    @if ($canDelete ?? false)
        <button type="button" class="btn btn-danger" wire:click="deleteTemplate('{{ $template->id }}')" wire:confirm="{{ __('ui.templates.confirm_delete') }}">{{ __('ui.delete') }}</button>
    @endif
</div>

