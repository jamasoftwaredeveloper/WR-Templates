<div>
    <x-header :title="__('ui.nav.account')" :subtitle="($profile['name'] ?? '').' · '.($profile['email'] ?? '')" />
    <div class="max-w-2xl space-y-5 p-4 sm:p-6">
        <section class="panel space-y-3 p-4">
            <h2 class="panel-title">{{ __('ui.fields.locale') }}</h2>
            <div class="flex gap-2">
                @foreach (['es' => 'Español', 'en' => 'English'] as $code => $language)
                    <button type="button" wire:click="setLocale('{{ $code }}')" @class(['btn', 'btn-primary' => app()->getLocale() === $code])>{{ $language }}</button>
                @endforeach
            </div>
        </section>

        <form wire:submit="changePassword" class="panel space-y-3 p-4">
            <h2 class="panel-title">{{ __('ui.account.change_password') }}</h2>
            <x-errors :except="['form.current_password', 'form.password', 'form.password_confirmation']" />
            <x-field name="current_password" type="password" required autocomplete="current-password" />
            <x-field name="password" type="password" required autocomplete="new-password" />
            <x-field name="password_confirmation" type="password" required autocomplete="new-password" />
            <p class="text-xs text-slate-500">{{ __('ui.account.password_hint') }}</p>
            <button type="submit" class="btn btn-primary">{{ __('ui.save') }}</button>
        </form>

        <section class="panel space-y-3 p-4">
            <p class="text-slate-600">{{ __('ui.account.sign_out_hint') }}</p>
            <div><button type="button" class="btn btn-danger" wire:click="signOut">{{ __('ui.account.sign_out') }}</button></div>
        </section>
    </div>
</div>
