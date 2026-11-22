<?php

namespace Database\Seeders;

use App\Models\Central\Package;
use Illuminate\Database\Seeder;

/** Three sample packages; the Master Admin changes names and prices on the Packages screen. */
class PackageSeeder extends Seeder
{
    public function run(): void
    {
        $packages = [
            [
                'name' => 'Starter',
                'price_per_agent' => 999,
                'max_agents' => 3,
                'included_incoming' => 1,
                'included_outgoing' => 1,
                'recording_days' => 30,
                'features' => ['incoming', 'reports'],
            ],
            [
                'name' => 'Growth',
                'price_per_agent' => 1799,
                'max_agents' => 25,
                'included_incoming' => 3,
                'included_outgoing' => 3,
                'recording_days' => 90,
                'features' => ['incoming', 'outgoing', 'facebook', 'reports'],
            ],
            [
                'name' => 'Pro',
                'price_per_agent' => 2999,
                'max_agents' => 200,
                'included_incoming' => 10,
                'included_outgoing' => 10,
                'recording_days' => 180,
                'features' => array_keys(Package::FEATURES),
            ],
        ];
        foreach ($packages as $package) {
            Package::firstOrCreate(['name' => $package['name']], $package);
        }
    }
}
