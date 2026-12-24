<?php

namespace App\Modules\Core\Support;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Two-step sign-in with an authenticator app (RFC 6238 TOTP, 6 digits, 30 seconds).
 * - The secret is stored encrypted and never logged.
 * - A code is accepted once: the time step used is remembered, so a code seen over a shoulder
 *   or intercepted cannot be replayed within its 30 seconds.
 * - One step of clock drift is tolerated either way.
 * - Recovery codes (for a lost phone) are shown once and stored only as SHA-256 hashes; each works once.
 */
class TwoFactor
{
    public const RECOVERY_CODES = 8;

    public function __construct(private Google2FA $engine = new Google2FA) {}

    public function newSecret(): string
    {
        return $this->engine->generateSecretKey(32);
    }

    /** Required for this user's role (config aid.two_factor). */
    public static function requiredFor(User $user): bool
    {
        return (bool) config('aid.two_factor.enforce')
            && $user->hasAnyRole(config('aid.two_factor.required_roles', []));
    }

    public static function enabled(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null && $user->two_factor_secret;
    }

    /** QR code for the authenticator app, as an SVG data URI (allowed by the CSP: img-src data:). */
    public function qrDataUri(User $user, string $secret): string
    {
        $uri = $this->engine->getQRCodeUrl(config('app.name', 'Aid Tracker'), $user->email, $secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(192, 1), new SvgImageBackEnd)))->writeString($uri);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /** Checks a 6-digit code against the user's (possibly not yet confirmed) secret, once only. */
    public function verifyCode(User $user, ?string $code): bool
    {
        $code = preg_replace('/\D/', '', (string) $code);
        if (strlen($code) !== 6 || ! $user->two_factor_secret) {
            return false;
        }
        // Returns the matched time step (an int) only if it is later than the last one used.
        $step = $this->engine->verifyKeyNewer($user->two_factor_secret, $code, (int) $user->two_factor_last_step, 1);
        if (! is_int($step)) {
            return false;
        }
        $user->forceFill(['two_factor_last_step' => $step])->save();

        return true;
    }

    /** Uses up one recovery code; returns false if it is not one of the user's unused codes. */
    public function useRecoveryCode(User $user, ?string $code): bool
    {
        $hash = self::hash((string) $code);
        $left = collect($user->two_factor_recovery_codes ?? []);
        if (! $left->contains(fn ($h) => hash_equals($h, $hash))) {
            return false;
        }
        $user->forceFill(['two_factor_recovery_codes' => $left->reject(fn ($h) => hash_equals($h, $hash))->values()->all()])->save();

        return true;
    }

    /** New set of recovery codes: stores the hashes, returns the plain codes to show once. */
    public function newRecoveryCodes(User $user): array
    {
        $codes = collect(range(1, self::RECOVERY_CODES))->map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)))->all();
        $user->forceFill(['two_factor_recovery_codes' => array_map([self::class, 'hash'], $codes)])->save();

        return $codes;
    }

    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null, 'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null, 'two_factor_last_step' => null,
        ])->save();
    }

    private static function hash(string $code): string
    {
        return hash('sha256', Str::lower(trim($code)));
    }
}
