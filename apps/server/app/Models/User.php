<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Laravel\Sanctum\HasApiTokens;
use Wr\Core\Models\User as CoreUser;

/** Server account. Credentials stay in a table that is never synchronized. */
class User extends CoreUser
{
    use HasApiTokens;

    public function credential(): HasOne
    {
        return $this->hasOne(UserCredential::class, 'user_id');
    }

    public function deviceSessions(): HasMany
    {
        return $this->hasMany(DeviceSession::class, 'user_id');
    }
}
