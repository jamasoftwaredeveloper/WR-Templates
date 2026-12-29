@props(['labels', 'columns', 'locked' => []])
<div id="list-columns" class="rounded-lg border border-line bg-gray-50 p-3">
    <div class="mb-2 flex items-center justify-between gap-2">
        <div class="text-xs font-semibold tracking-wide text-gray-500 uppercase">{{ __('ui.list.columns_setup') }}</div>
        <button type="button" class="btn btn-ghost btn-sm" wire:click="resetColumns">{{ __('ui.list.reset_columns') }}</button>
    </div>
    <ul class="space-y-1">
        @foreach ($labels as $key => $label)
            <li class="flex items-center gap-2 rounded-md bg-white px-2 py-1.5" wire:key="col-{{ $key }}-{{ in_array($key, $columns, true) ? '1' : '0' }}-{{ array_search($key, $columns, true) }}">
                <label class="flex min-w-0 flex-1 items-center gap-2">
                    <input type="checkbox" class="size-4 accent-accent" wire:click="toggleColumn('{{ $key }}')" @checked(in_array($key, $columns, true)) @disabled(in_array($key, $locked, true))>
                    <span class="truncate">{{ $label }}</span>
                </label>
                @if (in_array($key, $columns, true))
                    <button type="button" class="btn btn-ghost btn-sm px-2" wire:click="moveColumn('{{ $key }}', -1)" aria-label="{{ __('ui.list.move_up', ['column' => $label]) }}">↑</button>
                    <button type="button" class="btn btn-ghost btn-sm px-2" wire:click="moveColumn('{{ $key }}', 1)" aria-label="{{ __('ui.list.move_down', ['column' => $label]) }}">↓</button>
                @endif
            </li>
        @endforeach
    </ul>
</div>
