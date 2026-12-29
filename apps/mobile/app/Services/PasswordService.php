<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Models\UserCredential;
use Illuminate\Support\Facades\Hash;
use Wr\Core\Validation\Validate;

final class PasswordService
{
    public function set(User $user, string $password): void
    {
        UserCredential::query()->updateOrCreate(['user_id' => $user->id], ['password' => $password]);
        $user->unsetRelation('credential');
    }

    public function check(User $user, string $password): bool
    {
        $hash = $user->credential?->password;

        return is_string($hash) && $hash !== '' && Hash::check($password, $hash);
    }

    public function change(User $user, string $current, string $new): void
    {
        if (! $this->check($user, $current)) {
            Validate::fail('current_password', __('auth.password'));
        }

        $this->set($user, $new);
    }
}
