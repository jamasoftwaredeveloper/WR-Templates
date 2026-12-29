@props(['except' => []])
@php
    $messages = collect($errors->messages())
        ->reject(fn ($messages, $key) => collect($except)->contains(fn ($known) => $key === $known || str_starts_with($key, $known.'.')))
        ->flatten()->unique();
@endphp
@if ($messages->isNotEmpty())
    <div class="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">
        @foreach ($messages as $message)
            <p>{{ $message }}</p>
        @endforeach
    </div>
@endif
