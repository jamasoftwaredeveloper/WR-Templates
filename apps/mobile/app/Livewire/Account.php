<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Services\PasswordService;
use App\Services\UserService;
use Illuminate\Support\Facades\Auth;
use Wr\Core\Validation\Validate;

class Account extends Page
{
    public array $form = ['current_password' => '', 'password' => '', 'password_confirmation' => ''];

    public function setLocale(string $locale): void
    {
        if (in_array($locale, ['es', 'en'], true)) {
            session(['locale' => $locale]);
            $this->user()?->update(['locale' => $locale]);
            $this->redirectRoute('account');
        }
    }

    public function changePassword(): void
    {
        $done = $this->attempt(function (): true {
            $valid = Validate::run($this->form, [
                'current_password' => ['required', 'string', 'max:255'],
                'password' => ['required', 'different:current_password', ...UserService::passwordRules()],
                'password_confirmation' => ['required', 'same:password'],
            ]);

            app(PasswordService::class)->change($this->user(), $valid['current_password'], $valid['password']);

            return true;
        });

        if ($done) {
            $this->reset('form');
            $this->notify(__('ui.account.password_changed'));
        }
    }

    public function signOut(): void
    {
        Auth::logout();
        session()->invalidate();
        session()->regenerateToken();
        $this->redirectRoute('login');
    }

    public function render()
    {
        $user = $this->user();

        return view('livewire.account', [
            'profile' => ['name' => $user?->name, 'email' => $user?->email],
        ])->title(__('ui.nav.account'));
    }
}
