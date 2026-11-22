<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route guard by role:
 *   ->middleware('role:master')    Master Admin only
 *   ->middleware('role:manager')   Admin or sub-admin
 *   ->middleware('role:admin')     Admin only (people, settings)
 *   ->middleware('role:agent')     Agents only
 *   ->middleware('role:partner')   Partner (client company) logins only
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = $request->user();

        $allowed =
            $user &&
            match ($role) {
                'master' => $user->isMaster(),
                'manager' => $user->isManager(),
                'admin' => $user->isAdmin(),
                'agent' => $user->isAgent(),
                'partner' => $user->isPartner(),
                'team' => $user->isManager() || $user->isAgent(), // the call center staff (not partners)
                default => false,
            };

        if (! $allowed) {
            return $user ? redirect($user->homeUrl()) : redirect('/login');
        }

        return $next($request);
    }
}
