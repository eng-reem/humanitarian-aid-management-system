<?php

namespace App\Modules\Core\Support;

use Illuminate\Encryption\Encrypter;
use RuntimeException;

/**
 * Encrypts sensitive fields with AID_DATA_KEY, which is separate from APP_KEY,
 * so rotating the application key never makes beneficiary data unreadable.
 */
class DataEncrypter
{
    private Encrypter $encrypter;

    public function __construct(?string $key = null)
    {
        $key ??= config('aid.data_key');
        if (! $key) {
            throw new RuntimeException('AID_DATA_KEY is not set. Run: php artisan aid:keys');
        }
        $this->encrypter = new Encrypter(base64_decode(str_replace('base64:', '', $key)), 'AES-256-CBC');
    }

    public function encrypt(?string $value): ?string
    {
        return $value === null || $value === '' ? null : $this->encrypter->encryptString($value);
    }

    public function decrypt(?string $payload): ?string
    {
        return $payload === null ? null : $this->encrypter->decryptString($payload);
    }
}
