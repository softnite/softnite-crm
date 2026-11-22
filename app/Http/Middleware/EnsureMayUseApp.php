<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Someone who is already logged in is sent out as soon as their login is switched off, an agent is put on hold, or
 * the Admin is suspended / expired. Softnite's support login ("Login as Admin") is not stopped.
 */
class EnsureMayUseApp
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (
            $user &&
            tenancy()->initialized &&
            ! $request->session()->has('impersonator_id') &&
            (! $user->mayUseApp() || ! tenant()->isUsable())
        ) {
            Auth::guard()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login');
        }

        return $next($request);
    }
}
