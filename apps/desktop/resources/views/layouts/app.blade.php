<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? config('app.name') }} · {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('img/logo.png') }}">
    @vite('resources/css/app.css')
    @livewireStyles
</head>
<body class="min-h-dvh bg-surface" x-data="{ menuOpen: false }" x-on:keydown.escape.window="menuOpen = false" x-bind:class="menuOpen ? 'overflow-hidden' : ''">
    @php
        $items = \App\Support\Navigation::visible();
        $sheets = array_intersect_key($items, array_flip(['dashboard', 'projects', 'avalon', 'brookfield', 'catalogs']));
        $admin = array_intersect_key($items, array_flip(['menus', 'users', 'roles']));
        $profile = ['name' => auth()->user()?->name, 'email' => auth()->user()?->email];
        $adminActive = collect($admin)->contains(fn ($item) => request()->routeIs($item['route'], $item['route'].'.*'));
    @endphp

    <header class="sticky top-0 z-30 border-b border-line bg-white">
        <div class="flex items-center gap-2 px-3 py-2 sm:gap-3 sm:px-6">
            <button type="button" class="btn btn-ghost px-2 lg:hidden" x-on:click="menuOpen = true" aria-label="{{ __('ui.nav.open_menu') }}" aria-controls="app-menu">
                <x-icon name="menu" class="size-5" />
            </button>
            <x-brand size="sm" class="shrink-0" />
            <nav class="ml-2 hidden min-w-0 flex-1 items-center gap-1 overflow-x-auto lg:flex" aria-label="{{ __('ui.nav.operation') }}">
                @foreach ($sheets as $key => $item)
                    @php $active = request()->routeIs($item['route'], $item['route'].'.*'); @endphp
                    <a href="{{ route($item['route']) }}" wire:navigate @class(['nav-item', 'active' => $active]) @if($active) aria-current="page" @endif>
                        <x-icon :name="$item['icon']" class="size-4 shrink-0" />
                        <span class="truncate">{{ \App\Support\Navigation::label($key) }}</span>
                    </a>
                @endforeach
            </nav>
            <div class="ml-auto flex items-center gap-1 sm:gap-2">
                @if ($admin)
                    <div class="relative hidden lg:block" x-data="{ open: false }" x-on:click.outside="open = false">
                        <button type="button" class="btn btn-ghost" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-haspopup="true" @class(['bg-accent-soft text-accent' => $adminActive])>
                            {{ __('ui.nav.admin') }}
                        </button>
                        <div x-show="open" x-cloak class="absolute right-0 z-40 mt-1 w-52 rounded-xl border border-line bg-white p-1 shadow-lg">
                            @foreach ($admin as $key => $item)
                                @php $active = request()->routeIs($item['route'], $item['route'].'.*'); @endphp
                                <a href="{{ route($item['route']) }}" wire:navigate class="nav-item w-full" @class(['active' => $active])>
                                    <x-icon :name="$item['icon']" class="size-4 shrink-0" />
                                    {{ \App\Support\Navigation::label($key) }}
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
                <a href="{{ route('account') }}" wire:navigate class="flex min-w-0 items-center gap-2 rounded-lg px-1.5 py-1 hover:bg-gray-100 sm:px-2" @class(['bg-accent-soft' => request()->routeIs('account')])>
                    <span class="grid size-8 shrink-0 place-items-center rounded-full bg-accent text-xs font-semibold text-white">{{ mb_strtoupper(mb_substr($profile['name'] ?? '?', 0, 1)) }}</span>
                    <span class="hidden min-w-0 sm:block">
                        <span class="block truncate font-medium">{{ $profile['name'] ?? '' }}</span>
                        <span class="block text-xs text-gray-500">{{ __('ui.nav.account') }}</span>
                    </span>
                </a>
            </div>
        </div>
    </header>

    <div id="app-menu" x-show="menuOpen" x-cloak class="fixed inset-0 z-40 lg:hidden" role="dialog" aria-modal="true" aria-label="{{ __('ui.nav.menu') }}">
        <div class="absolute inset-0 bg-gray-950/40" x-on:click="menuOpen = false"></div>
        <aside class="relative flex h-full w-[min(20rem,88vw)] flex-col bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-line px-4 py-3">
                <x-brand size="sm" x-on:click="menuOpen = false" />
                <button type="button" class="btn btn-ghost px-2" x-on:click="menuOpen = false" aria-label="{{ __('ui.nav.close_menu') }}">
                    <x-icon name="close" class="size-5" />
                </button>
            </div>
            <nav class="nav-stack flex-1 space-y-5 overflow-y-auto px-3 py-4">
                @foreach (['operation' => $sheets, 'admin' => $admin] as $group => $links)
                    @if ($links)
                        <div class="space-y-1">
                            <div class="px-3 pb-1 text-[11px] font-semibold tracking-wider text-gray-400 uppercase">{{ __('ui.nav.'.$group) }}</div>
                            @foreach ($links as $key => $item)
                                @php $active = request()->routeIs($item['route'], $item['route'].'.*'); @endphp
                                <a href="{{ route($item['route']) }}" wire:navigate @class(['nav-item', 'active' => $active]) x-on:click="menuOpen = false">
                                    <x-icon :name="$item['icon']" class="size-4 shrink-0" />
                                    {{ \App\Support\Navigation::label($key) }}
                                </a>
                            @endforeach
                        </div>
                    @endif
                @endforeach
            </nav>
            <a href="{{ route('account') }}" wire:navigate class="m-3 flex items-center gap-2 rounded-lg border border-line px-3 py-2 hover:bg-gray-50" x-on:click="menuOpen = false">
                <span class="grid size-8 shrink-0 place-items-center rounded-full bg-accent text-xs font-semibold text-white">{{ mb_strtoupper(mb_substr($profile['name'] ?? '?', 0, 1)) }}</span>
                <span class="min-w-0">
                    <span class="block truncate font-medium">{{ $profile['name'] ?? '' }}</span>
                    <span class="block text-xs text-gray-500">{{ __('ui.nav.account') }}</span>
                </span>
            </a>
        </aside>
    </div>

    <main class="min-w-0">
        {{ $slot }}
    </main>

    @livewire('background-jobs')

    <div x-data="{ messages: [], push(text) { const id = Date.now() + Math.random(); this.messages.push({ id, text }); setTimeout(() => this.messages = this.messages.filter(m => m.id !== id), 3500) } }"
         x-on:notify.window="push($event.detail.message)"
         @if (session('notify')) x-init="push(@js(session('notify')))" @endif
         class="pointer-events-none fixed right-4 bottom-4 z-50 flex max-w-[calc(100vw-2rem)] flex-col gap-2" role="status" aria-live="polite">
        <template x-for="message in messages" :key="message.id">
            <div class="rounded-lg bg-ink px-4 py-2 text-white shadow-lg" x-text="message.text"></div>
        </template>
    </div>
    @livewireScripts
</body>
</html>
