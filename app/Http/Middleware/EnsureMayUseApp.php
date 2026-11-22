<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Someone who is already logged in is sent out as soon as their login is switched off, an agent is put on hold, or
 * the Admin is suspended. When the plan or the yearly maintenance is over, the Admin stays logged in but can only
 * renew; everyone else is sent out. Softnite's support login ("Login as Admin") is not stopped.
 */
class EnsureMayUseApp
{
    /** What an Admin can open while the plan is over. */
    private const RENEW_PATHS = [
        'admin/plan',
        'admin/plan/*',
        'admin/wallet',
        'admin/wallet/*',
        'account',
        'account/*',
        'two-factor',
        'trusted-computer',
        'language',
        'logout',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! tenancy()->initialized || $request->session()->has('impersonator_id')) {
            return $next($request);
        }
        $tenant = tenant();
        if (! $user->mayUseApp() || ! $tenant->isActive() || ($tenant->isExpired() && ! $user->isAdmin())) {
            Auth::guard()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login');
        }
        if ($tenant->isExpired() && ! $request->is(...self::RENEW_PATHS)) {
            return $request->expectsJson() && ! $request->header('X-Inertia')
                ? response()->json(['message' => __('Your plan is over. Please renew.')], 402)
                : redirect('/admin/plan');
        }

        return $next($request);
    }
}
