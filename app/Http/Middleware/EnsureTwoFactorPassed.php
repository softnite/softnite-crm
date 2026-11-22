<?php

namespace App\Http\Middleware;

use App\Support\TwoFactor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Someone with 2-step verification switched on must type the code from their phone once per login
 * (not on a computer they trusted for 30 days). Until then only the code page and logout are open.
 */
class EnsureTwoFactorPassed
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (
            $user &&
            TwoFactor::enabled($user) &&
            ! $request->session()->get('two_factor_passed') &&
            ! $request->is('two-factor', 'logout')
        ) {
            return $request->expectsJson() && ! $request->header('X-Inertia')
                ? response()->json(['message' => 'Two-step verification needed.'], 403)
                : redirect('/two-factor');
        }

        return $next($request);
    }
}
