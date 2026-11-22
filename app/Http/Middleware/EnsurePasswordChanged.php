<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A one-time password (crm:create-master) must be changed before anything else is opened. */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->must_change_password && ! $request->is('account', 'logout', 'two-factor', 'language')) {
            return redirect('/account')->with('error', __('Choose your own password first.'));
        }

        return $next($request);
    }
}
