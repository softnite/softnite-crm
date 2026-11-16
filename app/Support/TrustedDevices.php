<?php

namespace App\Support;

use App\Models\Central\TrustedDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * "Trust this computer for 30 days":
 *   - the person stays logged in on this computer for 30 days (no auto logout), and
 *   - the 2-step code is not asked again on this computer during those 30 days.
 * A random token goes into an encrypted, http-only cookie; the database keeps only its sha256 and which
 * user (scope + id) it belongs to. Logging out, or a password reset by the Master Admin, ends the trust.
 */
class TrustedDevices
{
    public const COOKIE = 'crm_trust';

    public const DAYS = 30;

    public static function remember(Request $request, string $scope, int $userId): void
    {
        $token = Str::random(64);
        TrustedDevice::create([
            'token_hash' => hash('sha256', $token),
            'scope' => $scope,
            'user_id' => $userId,
            'device' => mb_substr((string) $request->userAgent(), 0, 200),
            'ip' => $request->ip(),
            'last_used_at' => now(),
            'expires_at' => now()->addDays(self::DAYS),
        ]);
        Cookie::queue(Cookie::make(self::COOKIE, $token, self::DAYS * 24 * 60, '/', null, $request->isSecure(), true, false, 'lax'));
    }

    /** The valid trusted device of this browser, if any. */
    public static function current(Request $request): ?TrustedDevice
    {
        $token = (string) $request->cookie(self::COOKIE);
        if ($token === '') {
            return null;
        }

        return TrustedDevice::where('token_hash', hash('sha256', $token))->where('expires_at', '>', now())->first();
    }

    public static function trusts(Request $request, string $scope, int $userId): bool
    {
        $device = self::current($request);

        return $device && $device->scope === $scope && $device->user_id === $userId;
    }

    /** This browser stops being trusted (on logout). */
    public static function forget(Request $request): void
    {
        self::current($request)?->delete();
        Cookie::queue(Cookie::forget(self::COOKIE));
    }

    /** Every trusted computer of one user (or of a whole Admin when $userId is null) must log in again. */
    public static function forgetUser(string $scope, ?int $userId): void
    {
        TrustedDevice::where('scope', $scope)->when($userId, fn ($q) => $q->where('user_id', $userId))->delete();
    }
}
