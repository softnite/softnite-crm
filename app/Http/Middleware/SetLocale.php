<?php

namespace App\Http\Middleware;

use App\Support\Languages;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the app language: the logged-in person's own choice (users.locale),
 * else the language chosen on the login page (session), else English.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user()?->locale ?? $request->session()->get('locale', 'en');

        app()->setLocale(Languages::isValid($locale) ? $locale : 'en');

        return $next($request);
    }
}
