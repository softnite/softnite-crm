<?php

namespace App\Console\Commands;

use App\Models\Central\Tenant;
use App\Models\User;
use App\Support\TwoFactor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/** Run on the live server after the install and after every .env change. Must end with "All checks passed". */
class SecurityCheck extends Command
{
    /** Passwords that were used while building or testing. */
    private const TEST_PASSWORDS = ['change-me-now', 'password', 'qa-password-1', 'agent-pass', '12345678'];

    protected $signature = 'crm:security-check';

    protected $description = 'Check the live server settings and look for test passwords';

    public function handle(): int
    {
        $problems = array_filter([
            'APP_ENV must be production' => ! app()->isProduction(),
            'APP_DEBUG must be false' => (bool) config('app.debug'),
            'APP_URL must start with https://' => ! str_starts_with((string) config('app.url'), 'https://'),
            'APP_KEY is empty' => blank(config('app.key')),
            'SESSION_SECURE_COOKIE must be true' => ! config('session.secure'),
            'DB_USERNAME must not be root' => config('database.connections.mysql.username') === 'root',
            'DB_PASSWORD is empty' => blank(config('database.connections.mysql.password')),
            'MAIL_MAILER is log: no email goes out' => config('mail.default') === 'log',
            'VI_ALLOWED_IPS is empty: operator calls are refused until the operator gives its server IPs' => ! config(
                'crm.vi_allowed_ips',
            ),
            'public/storage is missing: run php artisan storage:link' => ! file_exists(public_path('storage')),
            'storage must be writable' => ! is_writable(storage_path()),
        ]);
        $problems = array_merge(array_keys($problems), $this->loginProblems());

        foreach ($problems as $problem) {
            $this->warn(" - $problem");
        }
        if ($problems) {
            $this->error(count($problems).' thing(s) to fix.');

            return self::FAILURE;
        }
        $this->info('All checks passed.');

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function loginProblems(): array
    {
        $problems = [];
        foreach (User::all() as $master) {
            if ($this->hasTestPassword($master)) {
                $problems[] = "Master {$master->email} has a test password";
            }
            if (! TwoFactor::enabled($master)) {
                $problems[] = "Master {$master->email} has no 2-step verification (My account)";
            }
        }
        foreach (Tenant::all() as $tenant) {
            foreach (
                $tenant->run(
                    fn () => User::where('is_active', true)
                        ->get()
                        ->filter(fn (User $u) => $this->hasTestPassword($u))
                        ->map(fn (User $u) => $u->email ?? $u->agent_code)
                        ->all(),
                ) as $login
            ) {
                $problems[] = "{$tenant->id}: $login has a test password";
            }
        }

        return $problems;
    }

    private function hasTestPassword(User $user): bool
    {
        foreach (self::TEST_PASSWORDS as $password) {
            if (Hash::check($password, (string) $user->password)) {
                return true;
            }
        }

        return false;
    }
}
