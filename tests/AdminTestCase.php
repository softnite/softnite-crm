<?php

namespace Tests;

use App\Models\Central\LoginDirectory;
use App\Models\Central\Package;
use App\Models\Central\Tenant;
use App\Models\User;
use App\Services\Tenants\CreateAdmin;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDO;

/**
 * Base for tests that run inside one Admin (tenant).
 *
 * - phpunit.xml points at separate MySQL databases (crm_test_central, crm_test_t_qa), so real data is never touched.
 * - The first test of a run rebuilds them from the migrations and creates the Admin "qa" and a Master Admin.
 * - Every test runs inside database transactions that are rolled back at the end.
 */
abstract class AdminTestCase extends TestCase
{
    public const ADMIN = 'qa';

    public const ADMIN_EMAIL = 'admin@qa.test';

    public const MASTER_EMAIL = 'master@qa.test';

    public const PASSWORD = 'qa-password-1';

    private static bool $built = false;

    protected User $admin;

    protected Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        if (! self::$built) {
            $this->buildDatabases();
            self::$built = true;
        }

        $this->tenant = Tenant::findOrFail(self::ADMIN);
        tenancy()->initialize($this->tenant);
        DB::connection('mysql')->beginTransaction();
        DB::connection('tenant')->beginTransaction();
        $this->admin = User::where('role', User::ADMIN)->firstOrFail();
    }

    protected function tearDown(): void
    {
        foreach (DB::getConnections() as $connection) {
            while ($connection->transactionLevel() > 0) {
                $connection->rollBack();
            }
        }
        tenancy()->end();

        parent::tearDown();
    }

    /** Acts as a logged-in person of this Admin, the way the login page leaves the session. */
    protected function signIn(?User $user = null): static
    {
        return $this->actingAs($user ?? $this->admin)->withSession(['auth_scope' => 'tenant:'.self::ADMIN, 'two_factor_passed' => true]);
    }

    /** Acts as the Master Admin (a user of the central database). */
    protected function signInMaster(): static
    {
        tenancy()->end();

        return $this->actingAs(User::where('email', self::MASTER_EMAIL)->firstOrFail())
            ->withSession(['auth_scope' => 'central', 'two_factor_passed' => true]);
    }

    /** Fresh central + Admin databases, once per test run. */
    private function buildDatabases(): void
    {
        $central = config('database.connections.mysql');
        // migrate:fresh wipes the database: stop if a cached config ignored phpunit.xml.
        if (! str_starts_with($central['database'], 'crm_test_') || ! str_starts_with(config('tenancy.database.prefix'), 'crm_test_')) {
            $this->fail('Tests must use the crm_test_* databases. Run "php artisan config:clear" and try again.');
        }
        $pdo = new PDO("mysql:host={$central['host']};port={$central['port']}", $central['username'], $central['password']);
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$central['database']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec('DROP DATABASE IF EXISTS `'.config('tenancy.database.prefix').self::ADMIN.'`');

        Artisan::call('migrate:fresh', ['--force' => true]);

        User::create(['name' => 'QA Master', 'email' => self::MASTER_EMAIL, 'password' => self::PASSWORD]);
        $package = Package::create([
            'name' => 'Test plan', 'price_per_agent' => 1000, 'max_agents' => 50, 'max_numbers' => 50,
            'recording_days' => 90, 'features' => array_keys(Package::FEATURES), 'is_active' => true,
        ]);
        app(CreateAdmin::class)->create([
            'code' => self::ADMIN, 'company_name' => 'QA Calls', 'contact_person' => 'QA Admin', 'mobile' => '9000000001',
            'email' => self::ADMIN_EMAIL, 'package_id' => $package->id, 'expiry_date' => now()->addYear()->toDateString(),
        ], self::PASSWORD);
        LoginDirectory::point(self::ADMIN_EMAIL, self::ADMIN);
    }
}
