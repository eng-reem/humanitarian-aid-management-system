<?php

namespace App\Modules\Core\Support;

use RuntimeException;

/**
 * HMAC-SHA256 blind index: allows exact-match search on encrypted fields
 * without decrypting. Each field gets its own sub-key derived with HKDF,
 * so equal values in different fields produce unrelated hashes.
 */
class BlindIndex
{
    public function __construct(private ?string $masterKey = null)
    {
        $this->masterKey ??= config('aid.blind_index_key');
        if (! $this->masterKey) {
            throw new RuntimeException('AID_BLIND_INDEX_KEY is not set. Run: php artisan aid:keys');
        }
    }

    public function hash(string $field, ?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $subKey = hash_hkdf('sha256', base64_decode(str_replace('base64:', '', $this->masterKey)), 32, $field.'.v1');

        return hash_hmac('sha256', $value, $subKey);
    }

    private const ARABIC_DIGITS = ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'];

    /**
     * Palestinian mobile numbers in one canonical form: 970 + 9 digits (e.g. 970599123456).
     * Accepts 0599…, 599…, +970 599…, 00970…, +972 599… and Arabic-Indic digits, so the
     * same phone always produces the same blind index.
     */
    public static function normalisePhone(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', strtr($phone, self::ARABIC_DIGITS));
        $digits = preg_replace('/^00/', '', $digits);
        $country = config('aid.phone_country_code', '970');

        if (preg_match('/^97[02](5\d{8})$/', $digits, $m)) {
            $digits = $country.$m[1];
        } elseif (preg_match('/^0(5\d{8})$/', $digits, $m) || preg_match('/^(5\d{8})$/', $digits, $m)) {
            $digits = $country.$m[1];
        }

        return $digits === '' ? null : $digits;
    }

    /** Jawwal (059) and Ooredoo (056) mobile numbers. */
    public static function isValidMobile(?string $normalised): bool
    {
        return (bool) preg_match('/^970(59|56)\d{7}$/', (string) $normalised);
    }

    /** Palestinian ID numbers: digits only. */
    public static function normaliseId(?string $id): ?string
    {
        if ($id === null) {
            return null;
        }
        $id = preg_replace('/\D+/', '', strtr($id, self::ARABIC_DIGITS));

        return $id === '' ? null : $id;
    }

    public static function normaliseCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
    }
}
