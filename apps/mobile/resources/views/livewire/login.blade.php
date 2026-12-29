<div class="w-full max-w-md">
    <div class="mb-6 flex flex-col items-center text-center">
        <div class="mb-4 flex flex-wrap items-center justify-center gap-4">
            <img src="{{ asset('img/logo.png') }}" alt="WR Window Cleaning & General Contractor" class="h-14 w-auto max-w-[14rem] object-contain">
            <img src="{{ asset('img/logo1.jpeg') }}" alt="Alpha Building Maintenance & Home Improvement" class="h-12 w-auto max-w-[11rem] object-contain">
        </div>
        <p class="text-gray-500">{{ __('ui.login.subtitle') }}</p>
        <p class="mt-1 text-xs font-medium tracking-wide text-accent uppercase">Móvil</p>
    </div>
    <form wire:submit="signIn" class="panel space-y-4 p-5 shadow-sm sm:p-6">
        <h1 class="text-base font-semibold">{{ __('ui.login.title') }}</h1>
        <x-field name="email" model="email" type="email" autocomplete="username" autofocus />
        <x-field name="password" model="password" type="password" autocomplete="current-password" />
        <button type="submit" class="btn btn-primary w-full py-2.5" wire:loading.attr="disabled">
            <span wire:loading.remove>{{ __('ui.login.submit') }}</span>
            <span wire:loading>{{ __('ui.login.loading') }}</span>
        </button>
    </form>
    <div class="mt-4 flex justify-center gap-1">
        @foreach (['es' => 'Español', 'en' => 'English'] as $code => $language)
            <button type="button" wire:click="setLocale('{{ $code }}')" @class(['btn btn-ghost btn-sm', 'text-accent underline' => app()->getLocale() === $code])>{{ $language }}</button>
        @endforeach
    </div>
</div>
