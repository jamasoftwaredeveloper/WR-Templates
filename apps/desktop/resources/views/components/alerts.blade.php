@props(['alerts'])
@if ($alerts)
    <div class="flex flex-wrap gap-1">
        @foreach ($alerts as $alert)
            <x-status :color="$alert->color" :label="$alert->name" />
        @endforeach
    </div>
@endif
