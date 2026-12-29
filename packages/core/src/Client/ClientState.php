<?php

declare(strict_types=1);

namespace Wr\Core\Client;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Key-value store for device and sync settings. */
final class ClientState
{
    public function get(string $key, mixed $default = null): mixed
    {
        $value = DB::table('client_state')->where('key', $key)->value('value');

        return $value === null ? $default : json_decode($value, true, 512, JSON_THROW_ON_ERROR);
    }

    public function put(string $key, mixed $value): void
    {
        if ($value === null) {
            $this->forget($key);

            return;
        }

        DB::table('client_state')->updateOrInsert(['key' => $key], ['value' => json_encode($value, JSON_THROW_ON_ERROR)]);
    }

    public function forget(string ...$keys): void
    {
        DB::table('client_state')->whereIn('key', $keys)->delete();
    }

    public function apiUrl(): string
    {
        return $this->get('api_url', rtrim((string) config('wr-client.api_url'), '/'));
    }

    public function locale(): string
    {
        $locale = $this->get('locale', config('app.locale'));

        return in_array($locale, ['es', 'en'], true) ? $locale : 'es';
    }

    /** Stable name for this installation, so a new login replaces its previous session. */
    public function deviceName(): string
    {
        $name = $this->get('device_name');

        if ($name === null) {
            $name = config('wr-client.platform').'-'.Str::uuid7();
            $this->put('device_name', $name);
        }

        return $name;
    }

    /** Bumped whenever synchronized data changes, so screens know when to refresh. */
    public function revision(): int
    {
        return (int) $this->get('revision', 0);
    }

    public function touch(): void
    {
        $this->put('revision', $this->revision() + 1);
    }
}
