<?php

namespace App\Console\Commands;

use App\Models\Central\LoginDirectory;
use App\Models\Central\TrustedDevice;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Makes the Master Admin login on a new server, or gives it a new password when it is lost.
 * Prints a one-time password: at the first login it must be changed (EnsurePasswordChanged).
 */
class CreateMaster extends Command
{
    protected $signature = 'crm:create-master {email}';

    protected $description = 'Create the Master Admin login, or reset its password (prints a one-time password)';

    public function handle(): int
    {
        $email = strtolower(trim($this->argument('email')));
        if (Validator::make(['email' => $email], ['email' => 'required|email'])->fails()) {
            $this->error('This is not an email address.');

            return self::FAILURE;
        }
        if (LoginDirectory::tenantFor($email)) {
            $this->error('This email is already the login of an Admin or agent. Choose another one.');

            return self::FAILURE;
        }

        $password = Str::password(16, symbols: false);
        $user = User::firstOrNew(['email' => $email]);
        $isNew = ! $user->exists;
        $user
            ->forceFill([
                'name' => $user->name ?: 'Softnite Master',
                'password' => $password,
                'must_change_password' => true,
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
            ])
            ->save();
        TrustedDevice::where('scope', 'central')->where('user_id', $user->id)->delete();

        $this->info($isNew ? 'Master Admin created.' : 'Master Admin password reset (2-step verification is off).');
        $this->line("  Login:    $email");
        $this->line("  Password: $password");
        $this->warn('Shown only once. It must be changed at the first login.');

        return self::SUCCESS;
    }
}
