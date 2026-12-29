@props(['name'])
@php
    $paths = [
        'chart' => 'M4 20V10m6 10V4m6 16v-7m4 7H3',
        'briefcase' => 'M3 8h18v11H3zM9 8V5h6v3M3 13h18',
        'receipt' => 'M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6',
        'cash' => 'M2 6h20v12H2zM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z',
        'chat' => 'M4 5h16v11H9l-5 4z',
        'list' => 'M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01',
        'users' => 'M16 20v-1a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v1M9.5 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM21 20v-1a4 4 0 0 0-3-3.8M16 4.2a3.5 3.5 0 0 1 0 6.6',
        'shield' => 'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z',
        'sync' => 'M20 11a8 8 0 0 0-14.8-4M4 4v4h4M4 13a8 8 0 0 0 14.8 4M20 20v-4h-4',
        'plus' => 'M12 5v14M5 12h14',
        'close' => 'M6 6l12 12M18 6L6 18',
        'trash' => 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13',
        'copy' => 'M9 9h11v11H9zM5 15H4V4h11v1',
        'back' => 'M15 18l-6-6 6-6',
        'menu' => 'M4 7h16M4 12h16M4 17h16',
        'search' => 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16zM21 21l-4.3-4.3',
        'filter' => 'M4 5h16l-6 7v5l-4 2v-7z',
        'columns' => 'M4 5h16v14H4zM10 5v14M16 5v14',
        'chevron' => 'M9 6l6 6-6 6',
        'download' => 'M12 4v12m0 0l-4-4m4 4l4-4M5 20h14',
        'upload' => 'M12 20V8m0 0l-4 4m4-4l4 4M5 4h14',
    ];
@endphp
<svg {{ $attributes->merge(['class' => 'size-4']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $paths[$name] ?? '' }}" /></svg>
