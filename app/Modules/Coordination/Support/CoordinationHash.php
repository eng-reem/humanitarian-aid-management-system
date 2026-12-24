<?php

namespace App\Modules\Coordination\Support;

use App\Modules\Core\Support\BlindIndex;

/**
 * The hash partners share: HMAC-SHA256 of the normalised ID number with a key agreed between
 * the agencies. Different from our internal blind index, so a shared list cannot be matched
 * against our own database by anyone who only has the partner key.
 */
class CoordinationHash
{
    public static function enabled(): bool
    {
        return (string) config('aid.coordination_key') !== '';
    }

    public static function of(?string $nationalId): ?string
    {
        $id = BlindIndex::normaliseId($nationalId);
        if (! $id || ! self::enabled()) {
            return null;
        }

        return hash_hmac('sha256', $id, (string) config('aid.coordination_key'));
    }

    /** Our modality as the shared assistance type. */
    public static function typeOf(string $modality): string
    {
        return ['food_parcel' => 'food', 'hygiene_kit' => 'hygiene', 'cash' => 'cash'][$modality] ?? 'other';
    }
}
