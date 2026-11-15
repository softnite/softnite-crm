<?php

namespace App\Jobs;

use Stancl\Tenancy\Contracts\TenantWithDatabase;

/**
 * Creates the tables of a new Admin's database (database/migrations/tenant).
 * Runs the migrator directly inside the Admin's database instead of calling an Artisan command.
 *
 * Later updates for all Admins:  php artisan tenants:migrate
 */
class MigrateTenantDatabase
{
    public function __construct(private TenantWithDatabase $tenant) {}

    public function handle(): void
    {
        $this->tenant->run(function () {
            $migrator = app('migrator');
            $migrator->setConnection('tenant');
            if (! $migrator->repositoryExists()) {
                $migrator->getRepository()->createRepository();
            }
            $migrator->run([database_path('migrations/tenant')]);
        });
    }
}
