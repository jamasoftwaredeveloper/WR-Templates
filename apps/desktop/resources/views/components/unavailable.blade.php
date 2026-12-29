@props(['message'])
<div class="panel space-y-2 p-4 text-center sm:p-6">
    <p class="font-medium">{{ __('ui.online_required') }}</p>
    <p class="text-slate-500">{{ $message }}</p>
    <button type="button" class="btn" wire:click="$refresh">{{ __('ui.retry') }}</button>
</div>
