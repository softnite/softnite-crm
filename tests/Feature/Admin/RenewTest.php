<?php

namespace Tests\Feature\Admin;

use App\Mail\SoftniteBill;
use App\Models\Central\Package;
use App\Models\Central\Tenant;
use App\Models\Central\WalletInvoice;
use App\Models\Central\WalletTransaction;
use App\Models\User;
use App\Services\Billing\BillingMode;
use App\Services\Billing\WalletRecharge;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\AdminTestCase;

/** The plan is over: login still works but only Renew opens. Renewal from the wallet; one maintenance bill a year. */
class RenewTest extends AdminTestCase
{
    private Package $package;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->package = $this->tenant->package;
        $this->package->update(['price_per_agent' => 1000, 'price_per_ai_agent' => 0, 'maintenance_fee' => 0]);
    }

    private function state(array $data): void
    {
        $this->tenant->update($data);
        $this->startNewRequest();
        $this->tenant = Tenant::findOrFail(self::ADMIN);
        tenancy()->initialize($this->tenant);
    }

    private function expirePlan(): void
    {
        $this->state(['billing_mode' => BillingMode::INVOICE, 'expiry_date' => today()->subDay(), 'wallet_balance' => 0]);
    }

    private function person(string $email, string $role): User
    {
        return User::create([
            'name' => 'Person',
            'role' => $role,
            'email' => $email,
            'password' => self::PASSWORD,
            'agent_kind' => 'human',
            'is_active' => true,
            'locale' => 'en',
        ]);
    }

    private function logIn(string $email): TestResponse
    {
        $this->startNewRequest(); // the login page does not know the Admin yet
        $this->post('/logout');

        return $this->post('/login', ['login' => $email, 'password' => self::PASSWORD]);
    }

    public function test_the_admin_logs_in_and_sees_only_renew(): void
    {
        $this->expirePlan();
        $this->logIn(self::ADMIN_EMAIL)->assertSessionHasNoErrors();

        foreach (['/admin', '/admin/leads', '/admin/agents', '/admin/settings', '/admin/whatsapp'] as $screen) {
            $this->signIn($this->admin)->get($screen)->assertRedirect('/admin/plan');
        }
        $this->signIn($this->admin)->postJson('/admin/leads', [])->assertStatus(402);
        foreach (['/admin/plan', '/admin/wallet', '/account'] as $screen) {
            $this->signIn($this->admin)->get($screen)->assertOk()->assertInertia(fn ($page) => $page->where('planExpired', true));
        }
    }

    public function test_agents_partners_and_sub_admins_cannot_log_in_meanwhile(): void
    {
        foreach ([User::AGENT, User::SUB_ADMIN, User::PARTNER] as $role) {
            $this->person("$role@qa.test", $role);
        }
        $this->expirePlan();
        foreach ([User::AGENT, User::SUB_ADMIN, User::PARTNER] as $role) {
            $this->logIn("$role@qa.test")->assertSessionHasErrors(['login' => 'The plan is over. Please ask your Admin to renew it.']);
        }
        // Someone who was already logged in is sent out
        tenancy()->initialize(Tenant::findOrFail(self::ADMIN));
        $agent = User::where('email', 'agent@qa.test')->firstOrFail();
        $this->signIn($agent)->get('/agent')->assertRedirect('/login');
    }

    public function test_a_suspended_admin_cannot_log_in_at_all(): void
    {
        $this->state(['status' => 'suspended']);
        $this->logIn(self::ADMIN_EMAIL)->assertSessionHasErrors(['login' => 'This account is suspended. Please contact Softnite.']);
    }

    public function test_renewing_takes_the_price_from_the_wallet_and_opens_everything_again(): void
    {
        $this->expirePlan();
        $this->person('asha@qa.test', User::AGENT); // 1 agent × ₹1000
        $renew = fn (int $months) => $this->signIn($this->admin)->post('/admin/plan/renew', ['months' => $months]);

        $renew(3)->assertSessionHas('error');
        $this->assertTrue(Tenant::findOrFail(self::ADMIN)->isExpired(), 'not enough money: nothing changed');
        $this->assertSame(0, WalletTransaction::where('reason', 'plan_renewal')->count());

        $this->state(['wallet_balance' => 3500]);
        $renew(3)->assertSessionHas('success');

        $tenant = Tenant::findOrFail(self::ADMIN);
        $this->assertSame(500.0, (float) $tenant->wallet_balance);
        $this->assertSame(today()->addMonthsNoOverflow(3)->subDay()->toDateString(), $tenant->expiry_date->toDateString());
        $this->assertSame(0, WalletInvoice::count(), 'no bill: GST was paid with the recharge');
        $this->state([]);
        $this->signIn($this->admin)->get('/admin/leads')->assertOk();
    }

    public function test_wallet_billing_has_no_valid_till(): void
    {
        $this->state(['billing_mode' => BillingMode::WALLET, 'expiry_date' => today()->subYear()]);
        $this->signIn($this->admin)->get('/admin/leads')->assertOk();
        $this->signIn($this->admin)->post('/admin/plan/renew', ['months' => 1])->assertStatus(422);
    }

    public function test_the_maintenance_bill_is_made_once_15_days_before(): void
    {
        $this->package->update(['maintenance_fee' => 12000]);
        $this->state(['maintenance_until' => today()->addDays(16)]);
        $this->nightly();
        $this->assertSame(0, WalletInvoice::count());

        $this->state(['maintenance_until' => today()->addDays(15)]);
        $this->nightly();
        $this->nightly();

        $bill = WalletInvoice::firstOrFail();
        $this->assertSame(1, WalletInvoice::count());
        $this->assertSame(['maintenance', 12000.0, 14160.0], [$bill->kind, (float) $bill->taxable, (float) $bill->total]);
        $this->assertSame(today()->addDays(15)->toDateString(), $bill->due_date->toDateString());
        Mail::assertSent(SoftniteBill::class, 1);
    }

    private function nightly(): void
    {
        $this->artisan('billing:daily')->assertSuccessful();
        tenancy()->initialize(Tenant::findOrFail(self::ADMIN));
    }

    public function test_paying_the_maintenance_adds_one_year(): void
    {
        $this->package->update(['maintenance_fee' => 12000]);
        $this->state(['maintenance_until' => today()->addDays(5)]);
        $this->signIn($this->admin)->post('/admin/plan/maintenance')->assertSessionHas('success');
        $this->signIn($this->admin)->post('/admin/plan/maintenance')->assertSessionHas('error');
        $bill = WalletInvoice::firstOrFail();

        app(WalletRecharge::class)->markPaid($bill, 'upi', 'UTR1');
        app(WalletRecharge::class)->markPaid($bill, 'upi', 'UTR1');

        $tenant = Tenant::findOrFail(self::ADMIN);
        $this->assertSame(today()->addDays(5)->addYear()->toDateString(), $tenant->maintenance_until->toDateString());
        $this->assertSame(0.0, (float) $tenant->wallet_balance, 'nothing goes into the wallet');
        $this->assertStringStartsWith('%PDF', app(WalletRecharge::class)->pdf($bill->fresh()));
    }

    public function test_unpaid_maintenance_stops_the_services_until_it_is_paid(): void
    {
        $this->package->update(['maintenance_fee' => 12000]);
        $this->state(['billing_mode' => BillingMode::WALLET, 'maintenance_until' => today()->subDay()]);
        $this->signIn($this->admin)->get('/admin/leads')->assertRedirect('/admin/plan');
        $this->signIn($this->admin)->post('/admin/plan/maintenance');
        $this->signIn($this->admin)
            ->get('/admin/plan')
            ->assertInertia(fn ($page) => $page->where('expired', true)->where('maintenance.bill.total', 14160));

        app(WalletRecharge::class)->markPaid(WalletInvoice::firstOrFail(), 'upi', 'UTR1');
        $this->state([]);
        $this->signIn($this->admin)->get('/admin/leads')->assertOk();
    }

    public function test_the_first_year_is_billed_at_once_with_15_days_to_pay(): void
    {
        $this->package->update(['maintenance_fee' => 12000]);
        $this->state(['maintenance_until' => null, 'maintenance_grace_until' => null, 'billing_mode' => BillingMode::WALLET]);
        $this->nightly();
        $this->nightly();
        $bill = WalletInvoice::firstOrFail();
        $this->assertSame(1, WalletInvoice::count());
        $this->assertSame(today()->addDays(15)->toDateString(), $bill->due_date->toDateString());
        $this->assertFalse(Tenant::findOrFail(self::ADMIN)->isExpired(), 'time to pay');

        Carbon::setTestNow(now()->addDays(16));
        $this->assertTrue(Tenant::findOrFail(self::ADMIN)->isExpired(), 'not paid');
        app(WalletRecharge::class)->markPaid($bill, 'upi', 'UTR1');
        $tenant = Tenant::findOrFail(self::ADMIN);
        $this->assertFalse($tenant->isExpired());
        // The paid year starts on the day of payment
        $this->assertSame(today()->addYear()->subDay()->toDateString(), $tenant->maintenance_until->toDateString());
        Carbon::setTestNow();
    }

    public function test_nothing_is_taken_from_the_wallet_while_the_services_are_stopped(): void
    {
        $this->package->update(['maintenance_fee' => 12000]);
        $this->state(['billing_mode' => BillingMode::WALLET, 'maintenance_until' => today()->subDay(), 'wallet_balance' => 5000]);
        $this->person('asha@qa.test', User::AGENT);
        $this->nightly();
        $this->assertSame(5000.0, (float) Tenant::findOrFail(self::ADMIN)->wallet_balance);
    }

    public function test_master_sets_the_fee_and_the_paid_till_date(): void
    {
        $this->signInMaster()
            ->put('/master/admins/'.self::ADMIN.'/maintenance', ['maintenance_until' => '2027-03-31'])
            ->assertSessionHasNoErrors();
        $this->assertSame('2027-03-31', Tenant::findOrFail(self::ADMIN)->maintenance_until->toDateString());
        $this->signInMaster()->put('/master/admins/'.self::ADMIN.'/maintenance', ['maintenance_until' => 'soon'])->assertSessionHasErrors();
    }
}
