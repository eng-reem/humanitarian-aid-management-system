<?php

namespace App\Modules\Core\Casts;

use App\Modules\Core\Support\DataEncrypter;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

class EncryptedData implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return app(DataEncrypter::class)->decrypt($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return app(DataEncrypter::class)->encrypt($value === null ? null : (string) $value);
    }
}
