@props(['title', 'subtitle' => null])
<header class="flex flex-col gap-3 border-b border-line bg-white px-4 py-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between sm:px-6">
    <div class="min-w-0">
        <h1 class="truncate text-lg font-semibold">{{ $title }}</h1>
        @if ($subtitle)
            <p class="text-xs text-gray-500">{{ $subtitle }}</p>
        @endif
    </div>
    @if ($slot->isNotEmpty())
        <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto sm:justify-end">{{ $slot }}</div>
    @endif
</header>
