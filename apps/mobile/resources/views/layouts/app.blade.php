<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#1f4b99">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <title>{{ $title ?? config('app.name') }} · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('img/logo.png') }}">
    @vite('resources/css/app.css')
    @livewireStyles
</head>
<body class="min-h-dvh bg-surface" x-data="{ menuOpen: false }" x-on:keydown.escape.window="menuOpen = false" x-bind:class="menuOpen ? 'overflow-hidden' : ''">
    @php
        $items = \App\Support\Navigation::visible();
        $tabs = array_intersect_key($items, array_flip(['dashboard', 'projects', 'avalon', 'brookfield']));
        $more = array_diff_key($items, $tabs);
        $profile = ['name' => auth()->user()?->name, 'email' => auth()->user()?->email];
        $moreActive = collect($more)->contains(fn ($item) => request()->routeIs($item['route'], $item['route'].'.*'))
            || request()->routeIs('account');
    @endphp

    <header class="sticky top-0 z-30 border-b border-line bg-white pt-[env(safe-area-inset-top)]">
        <div class="flex items-center gap-2 px-3 py-2">
            <x-brand size="sm" class="min-w-0 shrink" />
            <button type="button" class="btn btn-ghost ml-auto px-2" x-on:click="menuOpen = true" aria-label="{{ __('ui.nav.open_menu') }}" aria-controls="app-menu">
                <x-icon name="menu" class="size-5" />
            </button>
        </div>
    </header>

    <div id="app-menu" x-show="menuOpen" x-cloak class="fixed inset-0 z-40" role="dialog" aria-modal="true" aria-label="{{ __('ui.nav.menu') }}">
        <div class="absolute inset-0 bg-gray-950/40" x-on:click="menuOpen = false"></div>
        <aside class="relative ml-auto flex h-full w-[min(20rem,88vw)] flex-col bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-line px-4 py-3 pt-[max(0.75rem,env(safe-area-inset-top))]">
                <x-brand size="sm" x-on:click="menuOpen = false" />
                <button type="button" class="btn btn-ghost px-2" x-on:click="menuOpen = false" aria-label="{{ __('ui.nav.close_menu') }}">
                    <x-icon name="close" class="size-5" />
                </button>
            </div>
            <nav class="nav-stack flex-1 space-y-1 overflow-y-auto px-3 py-4">
                <div class="px-3 pb-1 text-[11px] font-semibold tracking-wider text-gray-400 uppercase">{{ __('ui.nav.operation') }}</div>
                @foreach ($items as $key => $item)
                    @php $active = request()->routeIs($item['route'], $item['route'].'.*'); @endphp
                    <a href="{{ route($item['route']) }}" wire:navigate @class(['nav-item', 'active' => $active]) x-on:click="menuOpen = false">
                        <x-icon :name="$item['icon']" class="size-4 shrink-0" />
                        {{ \App\Support\Navigation::label($key) }}
                    </a>
                @endforeach
            </nav>
            <a href="{{ route('account') }}" wire:navigate class="m-3 mb-[max(0.75rem,env(safe-area-inset-bottom))] flex items-center gap-2 rounded-lg border border-line px-3 py-2 hover:bg-gray-50" x-on:click="menuOpen = false">
                <span class="grid size-8 shrink-0 place-items-center rounded-full bg-accent text-xs font-semibold text-white">{{ mb_strtoupper(mb_substr($profile['name'] ?? '?', 0, 1)) }}</span>
                <span class="min-w-0">
                    <span class="block truncate font-medium">{{ $profile['name'] ?? '' }}</span>
                    <span class="block text-xs text-gray-500">{{ __('ui.nav.account') }}</span>
                </span>
            </a>
        </aside>
    </div>

    <main class="app-main min-w-0">
        {{ $slot }}
    </main>

    <nav class="tabbar" aria-label="{{ __('ui.nav.operation') }}">
        @foreach ($tabs as $key => $item)
            @php $active = request()->routeIs($item['route'], $item['route'].'.*'); @endphp
            <a href="{{ route($item['route']) }}" wire:navigate @class(['tabbar-item', 'active' => $active]) @if($active) aria-current="page" @endif>
                <x-icon :name="$item['icon']" class="size-5" />
                <span>{{ $key === 'brookfield' ? 'Brookfield' : \App\Support\Navigation::label($key) }}</span>
            </a>
        @endforeach
        <button type="button" @class(['tabbar-item', 'active' => $moreActive]) x-on:click="menuOpen = true" aria-label="{{ __('ui.nav.menu') }}">
            <x-icon name="list" class="size-5" />
            <span>{{ __('ui.nav.menu') }}</span>
        </button>
    </nav>

    @livewire('background-jobs')

    <div x-data="{ messages: [], push(text) { const id = Date.now() + Math.random(); this.messages.push({ id, text }); setTimeout(() => this.messages = this.messages.filter(m => m.id !== id), 3500) } }"
         x-on:notify.window="push($event.detail.message)"
         @if (session('notify')) x-init="push(@js(session('notify')))" @endif
         class="pointer-events-none fixed right-3 bottom-[calc(4.75rem+env(safe-area-inset-bottom))] z-50 flex max-w-[calc(100vw-1.5rem)] flex-col gap-2" role="status" aria-live="polite">
        <template x-for="message in messages" :key="message.id">
            <div class="rounded-lg bg-ink px-4 py-2 text-white shadow-lg" x-text="message.text"></div>
        </template>
    </div>
    @livewireScripts
</body>
</html>
