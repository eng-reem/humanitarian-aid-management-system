<?php

namespace App\Modules\DataQuality\Support;

/**
 * Normalises Arabic names so spelling variants match:
 * أحمد / احمد, فاطمة / فاطمه, مصطفى / مصطفي, diacritics and tatweel removed,
 * "عبد الله" and "عبدالله" treated the same.
 */
class ArabicName
{
    public static function normalise(?string $name): string
    {
        $s = mb_strtolower(trim((string) $name));
        $s = preg_replace('/[\x{064B}-\x{0652}\x{0670}\x{0640}]/u', '', $s);   // diacritics, superscript alef, tatweel
        $s = strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي']);
        $s = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $s);
        // (\b does not work for Arabic letters in PCRE, so word starts are matched explicitly.)
        $s = preg_replace('/(^|\s)(عبد|ابو|ام)\s+/u', '$1$2', $s);              // compound names written with or without a space
        $s = preg_replace('/(^|\s)ال/u', '$1', $s);                               // family names with or without "ال"

        return trim(preg_replace('/\s+/u', ' ', $s));
    }

    /** First and last token: "احمد محمد خالد النجار" and "احمد خالد النجار" share a key. */
    public static function shortKey(?string $name): string
    {
        $parts = explode(' ', self::normalise($name));

        return count($parts) > 1 ? $parts[0].' '.end($parts) : $parts[0];
    }
}
