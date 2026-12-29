<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasOne;
use Wr\Core\Models\User as CoreUser;

class User extends CoreUser
{
    public function credential(): HasOne
    {
        return $this->hasOne(UserCredential::class, 'user_id');
    }

    public function getAuthPassword(): string
    {
        return (string) ($this->credential?->password ?? '');
    }
}
