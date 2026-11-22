<?php

namespace Database\Seeders;

use App\Models\Central\Package;
use App\Models\Central\Tenant;
use App\Models\User;
use App\Services\Tenants\CreateAdmin;
use Illuminate\Database\Seeder;

/**
 * First start on a development computer (the live server uses crm:create-master and PackageSeeder):
 *   php artisan migrate --seed
 * Creates the Master Admin, three sample packages and the first Admin "softnite" (Softnite itself).
 * Logins and passwords come from .env (SEED_MASTER_EMAIL / SEED_MASTER_PASSWORD, SEED_ADMIN_EMAIL /
 * SEED_ADMIN_PASSWORD) — change the passwords after the first login.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::firstOrCreate(
            ['email' => env('SEED_MASTER_EMAIL', 'crm@softnite.in')],
            [
                'name' => 'Softnite Master',
                'password' => $this->password('SEED_MASTER_PASSWORD'),
            ],
        );

        $this->call(PackageSeeder::class);

        if (! Tenant::find('softnite')) {
            app(CreateAdmin::class)->create(
                [
                    'code' => 'softnite',
                    'company_name' => 'Softnite',
                    'contact_person' => 'Softnite Admin',
                    'mobile' => '9000000000',
                    'email' => env('SEED_ADMIN_EMAIL', 'admin@softnite.in'),
                    'package_id' => Package::where('name', 'Pro')->value('id'),
                ],
                $this->password('SEED_ADMIN_PASSWORD'),
            );
        }
    }

    /** Password from .env; on a local computer an empty one becomes "change-me-now". The live server must set it. */
    private function password(string $key): string
    {
        $password = (string) env($key);
        if ($password === '' && app()->isProduction()) {
            throw new \RuntimeException("Set $key in .env before seeding the live server.");
        }

        return $password !== '' ? $password : 'change-me-now';
    }
}
