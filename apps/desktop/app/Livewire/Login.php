<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Models\User;
use App\Support\Navigation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts::guest')]
class Login extends Component
{
    public string $email = '';

    public string $password = '';

    public function mount(): void
    {
        if (Auth::check()) {
            $this->redirect(Navigation::home());
        }
    }

    public function setLocale(string $locale): void
    {
        if (in_array($locale, ['es', 'en'], true)) {
            session(['locale' => $locale]);
            app()->setLocale($locale);
        }
    }

    public function signIn(): void
    {
        $this->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $key = 'login:'.mb_strtolower($this->email).'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }

        $user = User::query()->with('credential')->where('email', mb_strtolower(trim($this->email)))->first();

        if ($user === null || ! $user->is_active || ! Auth::attempt(['email' => $user->email, 'password' => $this->password])) {
            RateLimiter::hit($key, 60);
            $this->reset('password');

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        RateLimiter::clear($key);
        $this->reset('password');
        session()->regenerate();

        if (in_array($user->locale, ['es', 'en'], true) && session('locale') === null) {
            session(['locale' => $user->locale]);
            app()->setLocale($user->locale);
        }

        $this->redirect(Navigation::home());
    }

    public function render()
    {
        return view('livewire.login');
    }
}
