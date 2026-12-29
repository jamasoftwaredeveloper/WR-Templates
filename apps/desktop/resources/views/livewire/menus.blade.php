<div>
    <x-header :title="\App\Support\Navigation::label('menus')" :subtitle="__('ui.menus.hint')" />
    <div class="max-w-3xl space-y-4 p-4 sm:p-6">
        <form wire:submit="save" class="panel space-y-4 p-4">
            <x-errors />
            @foreach ($items as $key => $item)
                <div class="grid grid-cols-1 items-start gap-2 sm:grid-cols-[12rem_1fr] sm:gap-3">
                    <div>
                        <div class="text-sm font-medium">{{ $item['default'] }}</div>
                        <div class="text-xs text-slate-500">{{ $item['hint'] }}</div>
                    </div>
                    <div>
                        <input type="text" wire:model="labels.{{ $key }}" class="input" maxlength="80" aria-label="{{ $item['default'] }}">
                        @error('labels.'.$key) <p class="error">{{ $message }}</p> @enderror
                    </div>
                </div>
            @endforeach
            <div class="flex flex-wrap gap-2 pt-2">
                <button type="submit" class="btn btn-primary">{{ __('ui.save') }}</button>
                <button type="button" class="btn" wire:click="restore">{{ __('ui.menus.restore') }}</button>
            </div>
        </form>
    </div>
</div>
