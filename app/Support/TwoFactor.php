<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * 2-step verification with an authenticator app (Google Authenticator, Microsoft Authenticator …):
 * after the password, a 6-digit code from the phone is asked. 8 one-time recovery codes work if the phone is lost.
 * The secret and recovery codes are stored encrypted on the user.
 */
class TwoFactor
{
    public static function enabled(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null && $user->two_factor_secret !== null;
    }

    public static function newSecret(): string
    {
        return (new Google2FA)->generateSecretKey(32);
    }

    /** QR code (SVG) to scan in the authenticator app. */
    public static function qr(User $user, string $secret): string
    {
        $label = $user->email ?: $user->agent_code ?: $user->name;
        $url = (new Google2FA)->getQRCodeUrl('Softnite CRM', (string) $label, $secret);

        return Qr::svg($url, 200);
    }

    public static function checkCode(string $secret, string $code): bool
    {
        $code = preg_replace('/\D/', '', $code);

        return strlen($code) === 6 && (new Google2FA)->verifyKey($secret, $code, 1); // 1 = 30 s before / after
    }

    /** Switch on: save the secret, return the recovery codes to show once. @return string[] */
    public static function enable(User $user, string $secret): array
    {
        $codes = collect(range(1, 8))->map(fn () => Str::upper(Str::random(5).'-'.Str::random(5)))->all();
        $user
            ->forceFill([
                'two_factor_secret' => encrypt($secret),
                'two_factor_recovery_codes' => encrypt(json_encode($codes)),
                'two_factor_confirmed_at' => now(),
            ])
            ->save();

        return $codes;
    }

    public static function disable(User $user): void
    {
        $user
            ->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])
            ->save();
    }

    /** A code from the app, or one of the recovery codes (used up once used). */
    public static function verify(User $user, string $input): bool
    {
        if (! self::enabled($user)) {
            return false;
        }
        if (self::checkCode(decrypt($user->two_factor_secret), $input)) {
            return true;
        }
        $codes = json_decode(decrypt((string) $user->two_factor_recovery_codes), true) ?: [];
        $input = Str::upper(trim($input));
        if (in_array($input, $codes, true)) {
            $user
                ->forceFill(['two_factor_recovery_codes' => encrypt(json_encode(array_values(array_diff($codes, [$input]))))])
                ->save();

            return true;
        }

        return false;
    }
}
