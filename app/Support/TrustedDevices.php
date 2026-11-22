<?php

namespace App\Support;

use App\Models\Central\Tenant;
use App\Models\Central\TrustedDevice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * "Trust this computer for 30 days" (same flow as the Softnite ERP):
 *   1. a correct 2-step code          → offer()     the app shows the question (TrustComputerDialog.vue)
 *   2. "Yes, trust"                   → remember()  a random token: cookie in the browser, only its sha256 here
 *   3. the session ends               → restore()   the same person is logged in again, if they may still log in
 *   4. Logout, or a password reset by the Master Admin, ends the trust.
 */
class TrustedDevices
{
    public const COOKIE = 'crm_trust';

    public const DAYS = 30;

    private const OFFER = 'trust_computer_offer';

    /** After a correct 2-step code: ask (once) whether to trust this computer. */
    public static function offer(): void
    {
        session()->put(self::OFFER, true);
    }

    /** @return array{days: int, until: string}|null what the question shows, or null when there is nothing to ask */
    public static function pendingOffer(): ?array
    {
        return session(self::OFFER) ? ['days' => self::DAYS, 'until' => now()->addDays(self::DAYS)->toDateString()] : null;
    }

    public static function answered(): void
    {
        session()->forget(self::OFFER);
    }

    /** No logged-in session but a trust cookie: log that person in again. Every check of a normal login applies. */
    public static function restore(Request $request): void
    {
        if ($request->session()->has(Auth::guard()->getName()) || ! $request->hasCookie(self::COOKIE)) {
            return;
        }
        $device = self::current($request);
        $user = $device ? self::userFor($device) : null;
        if (! $user) {
            Cookie::queue(Cookie::forget(self::COOKIE)); // expired, removed, or the person may no longer log in

            return;
        }
        Auth::guard()->login($user);
        $request->session()->regenerate();
        $request->session()->put(['auth_scope' => $device->scope, 'two_factor_passed' => true]);
        $device->update(['last_used_at' => now(), 'ip' => $request->ip()]);
        if (tenancy()->initialized) {
            tenancy()->end(); // the middleware opens the database from the session, like on every request
        }
    }

    /** The trusted person, only if they may still log in. Leaves their database open when found. */
    private static function userFor(TrustedDevice $device): ?User
    {
        if ($device->scope === 'central') {
            return User::find($device->user_id);
        }
        $tenant = Tenant::find(Str::after($device->scope, 'tenant:'));
        if (! $tenant || ! $tenant->isActive()) {
            return null;
        }
        tenancy()->initialize($tenant);
        $user = User::find($device->user_id);
        if (! $user || ! $user->mayUseApp() || ($tenant->isExpired() && ! $user->isAdmin())) {
            tenancy()->end();

            return null;
        }

        return $user;
    }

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
        Cookie::queue(
            Cookie::make(self::COOKIE, $token, self::DAYS * 24 * 60, '/', null, $request->isSecure(), true, false, 'lax'),
        );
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
