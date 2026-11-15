<?php

namespace App\Services\Tenants;

use App\Models\Central\Tenant;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Master Admin adds a new Admin (customer company):
 *   1. a row in the central "tenants" table
 *   2. its own database crm_t_{code}, created and migrated automatically (TenancyServiceProvider → TenantCreated)
 *   3. inside it: the Admin's login and default settings
 */
class CreateAdmin
{
    public function create(array $data, string $password): Tenant
    {
        $tenant = Tenant::create([
            'id' => $data['code'],
            'company_name' => $data['company_name'],
            'contact_person' => $data['contact_person'],
            'mobile' => $data['mobile'],
            'email' => strtolower($data['email']),
            'package_id' => $data['package_id'] ?? null,
            'expiry_date' => $data['expiry_date'] ?? null,
            'status' => 'active',
            'webhook_token' => Str::random(32),
        ]);

        $tenant->run(function () use ($tenant, $password) {
            User::create([
                'name' => $tenant->contact_person,
                'email' => $tenant->email,
                'password' => $password,
                'role' => User::ADMIN,
                'phone_1' => $tenant->mobile,
                'takes_incoming' => false,
                'takes_outgoing' => false,
                'locale' => 'en',
            ]);

            $workDay = config('crm.work_day');
            Setting::put('operator', 'vi');
            Setting::put('work_start', $workDay['start']);
            Setting::put('work_end', $workDay['end']);
            Setting::put('lunch_minutes', $workDay['lunch_minutes']);
        });

        return $tenant;
    }
}
