<?php

namespace App\Http\Middleware;

use App\Support\Menus;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A sub-admin opens only the menus the Admin gave; the dashboard is open to every manager. */
class EnsureMenuAllowed
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('admin') && ! Menus::allows($request->user(), Menus::forPath($request->path()))) {
            return $request->expectsJson() && ! $request->header('X-Inertia')
                ? response()->json(['message' => 'Not allowed.'], 403)
                : redirect('/admin')->with('error', __('You do not have access to this menu. Ask your Admin.'));
        }

        return $next($request);
    }
}
