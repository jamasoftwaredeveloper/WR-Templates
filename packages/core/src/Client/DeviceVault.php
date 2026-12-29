<?php

declare(strict_types=1);

namespace Wr\Core\Client;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/** Encrypts secrets with a key generated once per installation. */
final class DeviceVault
{
    private ?Encrypter $encrypter = null;

    public function seal(array $data): string
    {
        return $this->encrypter()->encryptString(json_encode($data, JSON_THROW_ON_ERROR));
    }

    public function open(?string $payload): ?array
    {
        if ($payload === null) {
            return null;
        }

        try {
            return json_decode($this->encrypter()->decryptString($payload), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException) {
            return null;
        }
    }

    private function encrypter(): Encrypter
    {
        if ($this->encrypter !== null) {
            return $this->encrypter;
        }

        $path = $this->path();

        if ($path === null) {
            return $this->encrypter = new Encrypter(Encrypter::generateKey('aes-256-gcm'), 'aes-256-gcm');
        }

        if (! is_file($path)) {
            File::ensureDirectoryExists(dirname($path));
            $handle = @fopen($path, 'x');

            if ($handle !== false) {
                fwrite($handle, base64_encode(Encrypter::generateKey('aes-256-gcm')));
                fclose($handle);
                @chmod($path, 0600);
            }
        }

        return $this->encrypter = new Encrypter(base64_decode((string) file_get_contents($path), true) ?: '', 'aes-256-gcm');
    }

    /** Lives next to the device database, inside the user's private data folder. */
    private function path(): ?string
    {
        if ($path = config('wr-client.key_path')) {
            return $path;
        }

        $database = (string) DB::connection()->getDatabaseName();

        return $database === ':memory:' || $database === '' ? null : dirname($database).DIRECTORY_SEPARATOR.'wr-device.key';
    }
}
