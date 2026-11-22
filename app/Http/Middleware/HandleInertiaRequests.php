<?php

namespace App\Http\Middleware;

use App\Http\Controllers\ChatController;
use App\Models\User;
use App\Services\Alerts\Alerts;
use App\Support\Languages;
use App\Support\TrustedDevices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Inertia\Middleware;

/**
 * Data every page gets: who is logged in (no secrets), which Admin, the app language with its
 * translations (lang/{code}.json), and flash messages.
 */
class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        $user = $request->user();
        $locale = app()->getLocale();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user
                    ? [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'agent_code' => $user->agent_code,
                        'role' => $user->isMaster() ? 'master' : $user->role,
                        'agent_kind' => $user->agent_kind,
                        'status' => $user->status,
                        'locale' => $user->locale ?? 'en',
                        'photo' => $user->photo_path ? "/photos/{$user->id}?v=".crc32($user->photo_path) : null,
                    ]
                    : null,
                // Menus a sub-admin may open (null = all)
                'menus' => $user && tenancy()->initialized && $user->role === User::SUB_ADMIN ? $user->menus ?? [] : null,
                'loginAs' => (bool) $request->session()->get('impersonator_id'),
            ],
            'company' => tenancy()->initialized ? tenant('company_name') : 'Softnite',
            // Video calls are a paid add-on the Master Admin switches on per Admin.
            // "Trust this computer for 30 days?", right after a correct 2-step code.
            'trustOffer' => $user ? TrustedDevices::pendingOffer() : null,
            'videoEnabled' => tenancy()->initialized && (bool) tenant('video_enabled'),
            // Admin: show a "low balance" strip when the wallet is below the alert amount (only if a paid service is on:
            // video calls, or a per-minute call price).
            'walletLow' => fn () => tenancy()->initialized &&
            $user?->isAdmin() &&
            (tenant('video_enabled') || tenant()->chargesCalls() || tenant()->paysFromWallet()) &&
            (float) tenant('wallet_balance') < (float) tenant('wallet_alert_amount')
                ? (float) tenant('wallet_balance')
                : null,
            'locale' => $locale,
            'translations' => fn () => $this->translations($locale),
            'languages' => fn () => Languages::options(),
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                // 2-step setup (QR, shown once) and the recovery codes right after switching it on
                'twoFactorSetup' => $request->session()->get('twoFactorSetup'),
                'recoveryCodes' => $request->session()->get('recoveryCodes'),
            ],
            // Partner: unread notifications and chat messages (badges in the menu)
            'unread' => fn () => $user?->isPartner()
                ? ['alerts' => Alerts::unreadFor($user), 'chat' => ChatController::unreadFor($user)]
                : null,
            // Admin: plan ends within 10 days → a "renew" strip (days left; 0 = ends today).
            'planEndsIn' => fn () => tenancy()->initialized &&
            $user?->isAdmin() &&
            ($end = tenant()->servicesEndOn()) !== null &&
            ($days = (int) today()->diffInDays($end, false)) <= 10
                ? max(0, $days)
                : null,
            // Plan over: the Admin's menu has only Renew, Wallet and My account
            'planExpired' => tenancy()->initialized && $user?->isAdmin() && tenant()->isExpired(),
            // The Admin's own logo (set by the Master Admin) for the Admin, its people and the browser tab.
            'brandLogo' => tenancy()->initialized ? tenant()->logoUrl() : null,
        ];
    }

    /** English needs no file: the English text is the key. */
    private function translations(string $locale): array
    {
        $path = lang_path("$locale.json");

        return $locale !== 'en' && File::exists($path) ? json_decode(File::get($path), true) : [];
    }
}
