<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DeviceSession;
use App\Models\User;
use App\Models\UserCredential;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Wr\Core\Enums\Permission;
use Wr\Core\Sync\RecordSerializer;
use Wr\Core\Validation\Validate;

/** Issues short-lived access tokens and rotating refresh tokens per device. */
final class SessionService
{
    public function login(string $email, string $password, string $deviceName): array
    {
        $user = User::query()->with('credential')->where('email', mb_strtolower(trim($email)))->first();
        if ($user?->credential === null) {
            // Spend the same hashing time whether or not the account exists.
            Hash::make($password);
            Validate::fail('email', __('auth.failed'));
        }

        $valid = Hash::check($password, $user->credential->password);

        if (! $valid || ! $user->is_active) {
            Validate::fail('email', __('auth.failed'));
        }

        return DB::transaction(function () use ($user, $deviceName): array {
            $this->revokeWhere(['user_id' => $user->id, 'device_name' => $deviceName]);

            $session = new DeviceSession(['user_id' => $user->id, 'device_name' => $deviceName]);

            return $this->issue($user, $session);
        });
    }

    public function refresh(string $refreshToken): array
    {
        $result = DB::transaction(function () use ($refreshToken): ?array {
            $session = DeviceSession::query()
                ->where('refresh_token_hash', hash('sha256', $refreshToken))
                ->lockForUpdate()
                ->first();

            if ($session === null) {
                return null;
            }

            $user = $session->user;

            if ($user === null || ! $user->is_active || $session->expires_at->isPast()) {
                $this->close($session);

                return null;
            }

            return $this->issue($user, $session);
        });

        return $result ?? throw new AuthenticationException;
    }

    public function logout(User $user): void
    {
        $token = $user->currentAccessToken();

        if (! $token instanceof PersonalAccessToken) {
            return;
        }

        DeviceSession::query()->where('access_token_id', $token->getKey())->delete();
        $token->delete();
    }

    public function changePassword(User $user, string $current, string $new): void
    {
        $credential = $user->credential;

        if ($credential === null || ! Hash::check($current, $credential->password)) {
            Validate::fail('current_password', __('server.errors.wrong_password'));
        }

        DB::transaction(function () use ($user, $new): void {
            $this->setPassword($user, $new);
            $token = $user->currentAccessToken();
            $keep = $token instanceof PersonalAccessToken ? $token->getKey() : null;

            $user->deviceSessions()
                ->when($keep, fn ($query) => $query->where(fn ($query) => $query->whereNull('access_token_id')->orWhere('access_token_id', '!=', $keep)))
                ->get()
                ->each(fn (DeviceSession $session) => $this->close($session));
        });
    }

    public function setPassword(User $user, string $password): void
    {
        UserCredential::query()->updateOrCreate(['user_id' => $user->id], ['password' => $password]);
        $user->unsetRelation('credential');
    }

    public function revokeAll(User $user): void
    {
        $user->deviceSessions()->delete();
        $user->tokens()->delete();
    }

    public static function profile(User $user): array
    {
        $policy = $user->accessPolicy();

        return [
            ...RecordSerializer::row($user),
            'rank' => $policy->rank,
            'permissions' => array_map(fn (Permission $permission): string => $permission->value, $policy->permissions),
        ];
    }

    private function issue(User $user, DeviceSession $session): array
    {
        if ($session->access_token_id) {
            PersonalAccessToken::query()->whereKey($session->access_token_id)->delete();
        }

        $accessExpires = now()->addMinutes(config('server.access_token_minutes'));
        $access = $user->createToken($session->device_name, ['*'], $accessExpires);
        $refresh = Str::random(80);

        $session->fill([
            'access_token_id' => $access->accessToken->getKey(),
            'refresh_token_hash' => hash('sha256', $refresh),
            'expires_at' => now()->addDays(config('server.refresh_token_days')),
        ])->save();

        return [
            'access_token' => $access->plainTextToken,
            'access_expires_at' => $accessExpires->toIso8601ZuluString(),
            'refresh_token' => $refresh,
            'refresh_expires_at' => $session->expires_at->toIso8601ZuluString(),
            'user' => self::profile($user),
        ];
    }

    private function revokeWhere(array $where): void
    {
        DeviceSession::query()->where($where)->get()->each(fn (DeviceSession $session) => $this->close($session));
    }

    private function close(DeviceSession $session): void
    {
        if ($session->access_token_id) {
            PersonalAccessToken::query()->whereKey($session->access_token_id)->delete();
        }

        $session->delete();
    }
}
