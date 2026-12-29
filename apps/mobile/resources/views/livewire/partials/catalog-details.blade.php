@use('App\Livewire\Catalogs')
<div class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2 xl:grid-cols-3">
    @foreach ($columnLabels as $column => $label)
        @continue($column === 'name')
        <div>
            <div class="text-xs font-medium text-gray-500">{{ $label }}</div>
            <div class="mt-1">
                @if ($column === 'color')
                    <span class="inline-flex items-center gap-2"><span class="size-3 rounded-full" style="background-color: {{ \App\Support\Format::color($record->color) }}"></span>{{ $record->color }}</span>
                @else
                    {{ Catalogs::cellValue($record, $column, $entity) }}
                @endif
            </div>
        </div>
    @endforeach
    @if ($entity === \Wr\Core\Sync\Entity::Companies)
        <div class="sm:col-span-2 xl:col-span-3">
            <div class="text-xs font-medium text-gray-500">{{ __('ui.fields.address') }}</div>
            <div class="mt-1">{{ $record->address ?: '—' }}</div>
        </div>
    @endif
</div>
