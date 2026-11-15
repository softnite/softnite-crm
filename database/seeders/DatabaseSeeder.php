<?php

namespace Database\Seeders;

use App\Models\Central\Package;
use App\Models\Central\Tenant;
use App\Models\User;
use App\Services\Tenants\CreateAdmin;
use Illuminate\Database\Seeder;

/**
 * First start on a new computer / server:
 *   php artisan migrate --seed
 * Creates the Master Admin, three sample packages and the first Admin "softnite" (Softnite itself).
 * Logins and passwords come from .env (SEED_MASTER_EMAIL / SEED_MASTER_PASSWORD, SEED_ADMIN_EMAIL /
 * SEED_ADMIN_PASSWORD) — change the passwords after the first login.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::firstOrCreate(['email' => env('SEED_MASTER_EMAIL', 'master@softnite.in')], [
            'name' => 'Softnite Master',
            'password' => env('SEED_MASTER_PASSWORD', 'change-me-now'),
        ]);

        $packages = [
            ['name' => 'Starter', 'price_per_agent' => 999, 'max_agents' => 3, 'max_numbers' => 1, 'recording_days' => 30, 'features' => ['incoming', 'reports']],
            ['name' => 'Growth', 'price_per_agent' => 1799, 'max_agents' => 25, 'max_numbers' => 3, 'recording_days' => 90, 'features' => ['incoming', 'outgoing', 'facebook', 'reports']],
            ['name' => 'Pro', 'price_per_agent' => 2999, 'max_agents' => 200, 'max_numbers' => 10, 'recording_days' => 180, 'features' => array_keys(Package::FEATURES)],
        ];
        foreach ($packages as $p) {
            Package::firstOrCreate(['name' => $p['name']], $p);
        }

        if (! Tenant::find('softnite')) {
            app(CreateAdmin::class)->create([
                'code' => 'softnite',
                'company_name' => 'Softnite',
                'contact_person' => 'Softnite Admin',
                'mobile' => '9000000000',
                'email' => env('SEED_ADMIN_EMAIL', 'admin@softnite.in'),
                'package_id' => Package::where('name', 'Pro')->value('id'),
            ], env('SEED_ADMIN_PASSWORD', 'change-me-now'));
        }
    }
}
