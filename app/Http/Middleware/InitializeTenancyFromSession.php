<?php

namespace App\Http\Middleware;

use App\Models\Central\Tenant;
use App\Support\TrustedDevices;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * One login page serves every Admin, so the Admin is not in the URL.
 * After login the session carries an "auth_scope":
 *   "central"      → Master Admin, central database
 *   "tenant:{id}"  → that Admin's own database
 * This middleware opens the right database before anything reads the logged-in user.
 */
class InitializeTenancyFromSession
{
    public function handle(Request $request, Closure $next): Response
    {
        TrustedDevices::restore($request);
        $scope = (string) $request->session()->get('auth_scope', '');

        if (str_starts_with($scope, 'tenant:')) {
            $tenant = Tenant::find(substr($scope, 7));
            if (! $tenant) {
                return $this->logout($request);
            }
            tenancy()->initialize($tenant);
        }

        // A logged-in session without a scope is never trusted: user ids repeat across databases.
        if ($scope === '' && $request->session()->has(Auth::guard()->getName())) {
            return $this->logout($request);
        }

        return $next($request);
    }

    private function logout(Request $request): Response
    {
        Auth::guard()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
