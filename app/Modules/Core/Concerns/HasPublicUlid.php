<?php

namespace App\Modules\Core\Concerns;

use Illuminate\Database\Eloquent\Concerns\HasUlids;

/**
 * Internal integer keys stay private; URLs and the API use a ULID (FR-API-9).
 */
trait HasPublicUlid
{
    use HasUlids;

    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }
}
