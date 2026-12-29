@props(['title', 'width' => 'max-w-2xl'])
<div class="fixed inset-0 z-40 flex items-end justify-center bg-gray-950/40 sm:items-stretch sm:justify-end" x-data x-on:keydown.escape.window="$wire.close()" wire:click.self="close">
    <div class="flex h-[100dvh] w-full {{ $width }} flex-col bg-white shadow-xl sm:h-full" role="dialog" aria-modal="true" aria-label="{{ $title }}">
        <div class="flex items-center justify-between gap-3 border-b border-line px-4 py-3 sm:px-5">
            <h2 class="min-w-0 truncate text-base font-semibold">{{ $title }}</h2>
            <button type="button" class="btn btn-ghost btn-sm shrink-0" wire:click="close" aria-label="{{ __('ui.close') }}"><x-icon name="close" /></button>
        </div>
        <div class="flex-1 space-y-5 overflow-y-auto p-4 sm:p-5">
            {{ $slot }}
        </div>
        @isset($footer)
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-line px-4 py-3 sm:px-5">{{ $footer }}</div>
        @endisset
    </div>
</div>
