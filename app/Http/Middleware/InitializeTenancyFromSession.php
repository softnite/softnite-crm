<?php

namespace App\Http\Middleware;

use App\Models\Central\Tenant;
use App\Models\User;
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
        $this->loginFromTrustedComputer($request);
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

    /**
     * "Trust this computer for 30 days": when the session has run out but this browser carries a valid trust
     * cookie, log the same person in again (in the right database) — no auto logout for 30 days.
     */
    private function loginFromTrustedComputer(Request $request): void
    {
        if ($request->session()->has(Auth::guard()->getName()) || ! $request->hasCookie(TrustedDevices::COOKIE)) {
            return;
        }
        $device = TrustedDevices::current($request);
        if (! $device) {
            return;
        }
        $tenant = str_starts_with($device->scope, 'tenant:') ? Tenant::find(substr($device->scope, 7)) : null;
        if ($device->scope !== 'central' && (! $tenant || ! $tenant->isUsable())) {
            return;
        }
        $tenant && tenancy()->initialize($tenant);
        $user = User::find($device->user_id);
        if (! $user || ($tenant && ! $user->is_active)) {
            $tenant && tenancy()->end();

            return;
        }
        Auth::guard()->login($user);
        $request->session()->regenerate();
        $request->session()->put(['auth_scope' => $device->scope, 'two_factor_passed' => true]);
        $device->update(['last_used_at' => now(), 'ip' => $request->ip()]);
        $tenant && tenancy()->end(); // opened again below from the session, like every request
    }

    private function logout(Request $request): Response
    {
        Auth::guard()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
