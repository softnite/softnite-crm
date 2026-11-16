<?php

namespace App\Providers;

use App\Models\Central\LoginDirectory;
use App\Models\Central\Tenant;
use App\Models\User;
use App\Support\Languages;
use App\Support\TrustedDevices;
use App\Support\TwoFactor;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Fortify;

/**
 * Login for everyone on one page.
 *   1. the email is a central user          → Master Admin (central database)
 *   2. the email / agent ID is in the
 *      login directory                      → open that Admin's database and check there
 */
class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // After the password: 2-step code if switched on (not on a trusted computer), then each role's home page.
        // "Trust this computer" (trust_device) keeps this computer logged in for 30 days.
        $this->app->instance(LoginResponse::class, new class implements LoginResponse
        {
            public function toResponse($request)
            {
                $user = $request->user();
                $trust = $request->boolean('trust_device');
                if (TwoFactor::enabled($user) && ! TrustedDevices::trusts($request, $user->scope(), $user->id)) {
                    $request->session()->put(['two_factor_passed' => false, 'two_factor_trust' => $trust]);

                    return redirect('/two-factor');
                }
                $request->session()->put('two_factor_passed', true);
                if ($trust && ! TrustedDevices::trusts($request, $user->scope(), $user->id)) {
                    TrustedDevices::remember($request, $user->scope(), $user->id);
                }

                return redirect()->intended($user->homeUrl());
            }
        });
    }

    public function boot(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'status' => $request->session()->get('status'),
            'languages' => Languages::options(),
        ]));

        Fortify::authenticateUsing(fn (Request $request) => $this->authenticate($request));

        // Logging out on a trusted computer ends the trust for that computer.
        Event::listen(Logout::class, fn () => TrustedDevices::forget(request()));

        RateLimiter::for('login', function (Request $request) {
            $login = Str::transliterate(Str::lower((string) $request->input(Fortify::username())));

            return [
                Limit::perMinute(5)->by($login.'|'.$request->ip()),
                Limit::perMinute(30)->by('ip|'.$request->ip()),
            ];
        });
    }

    private function authenticate(Request $request): ?User
    {
        $login = Str::lower(trim((string) $request->input(Fortify::username())));
        $password = (string) $request->input('password');

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        $master = User::where('email', $login)->first();
        if ($master) {
            if (! Hash::check($password, $master->password)) {
                return null;
            }
            $request->session()->put('auth_scope', 'central');

            return $master;
        }

        $tenant = ($id = LoginDirectory::tenantFor($login)) ? Tenant::find($id) : null;
        if (! $tenant) {
            return null;
        }

        tenancy()->initialize($tenant);
        $user = User::where('email', $login)->orWhere('agent_code', $login)->first();
        if (! $user || ! Hash::check($password, $user->password)) {
            tenancy()->end();

            return null;
        }

        if ($user->billing_hold) {
            tenancy()->end();
            throw ValidationException::withMessages([Fortify::username() => __('The wallet balance is too low for your monthly fee. Please ask your Admin to recharge.')]);
        }

        if (! $user->is_active || ! $tenant->isUsable()) {
            tenancy()->end();
            throw ValidationException::withMessages([
                Fortify::username() => ! $user->is_active
                    ? __('Your login is switched off. Please contact your Admin.')
                    : __('This account is suspended or its package has expired. Please contact Softnite.'),
            ]);
        }

        $request->session()->put('auth_scope', 'tenant:'.$tenant->id);

        return $user;
    }
}
