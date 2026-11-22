<?php

namespace Tests\Feature\Login;

use App\Models\Central\TrustedDevice;
use App\Models\User;
use App\Support\TrustedDevices;
use App\Support\TwoFactor;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\AdminTestCase;

/** Login like the ERP: password → 2-step code → then the question "trust this computer for 30 days?". */
class TrustedComputerTest extends AdminTestCase
{
    private const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    protected function setUp(): void
    {
        parent::setUp();
        TwoFactor::enable($this->admin, self::SECRET);
        // A login request reconnects the Admin's database, so what a login test needs must be committed.
        DB::connection('tenant')->commit();
        tenancy()->end();
    }

    protected function tearDown(): void
    {
        tenancy()->end();
        $this->tenant->run(
            fn () => User::where('role', User::ADMIN)->update([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'is_active' => true,
                'billing_hold' => false,
            ]),
        );
        parent::tearDown();
    }

    private function passwordAndCode(): void
    {
        $this->post('/login', ['login' => self::ADMIN_EMAIL, 'password' => self::PASSWORD])->assertRedirect('/two-factor');
        $this->post('/two-factor', ['code' => (new Google2FA)->getCurrentOtp(self::SECRET)])->assertRedirect('/admin');
    }

    public function test_the_password_step_never_trusts_the_computer(): void
    {
        $this->post('/login', [
            'login' => self::ADMIN_EMAIL,
            'password' => self::PASSWORD,
            'trust_device' => true,
        ])->assertRedirect('/two-factor');
        $this->assertSame(0, TrustedDevice::count());
        $this->get('/admin')->assertRedirect('/two-factor');
    }

    public function test_after_the_code_the_question_is_asked_once(): void
    {
        $this->passwordAndCode();
        $this->assertSame(0, TrustedDevice::count());
        $this->get('/admin')->assertInertia(fn ($page) => $page->where('trustOffer.days', 30));

        $this->post('/trusted-computer', ['trust' => false]);
        $this->assertSame(0, TrustedDevice::count());
        $this->get('/admin')->assertInertia(fn ($page) => $page->where('trustOffer', null));
    }

    public function test_yes_keeps_the_computer_logged_in_after_the_session_ends(): void
    {
        $this->passwordAndCode();
        $token = $this->post('/trusted-computer', ['trust' => true])
            ->getCookie(TrustedDevices::COOKIE)
            ->getValue();
        $this->assertSame(1, TrustedDevice::count());

        $this->endSession();
        $this->withCookie(TrustedDevices::COOKIE, $token)->get('/admin')->assertOk();
    }

    public function test_a_switched_off_person_is_not_let_in_by_the_trust(): void
    {
        $this->passwordAndCode();
        $token = $this->post('/trusted-computer', ['trust' => true])
            ->getCookie(TrustedDevices::COOKIE)
            ->getValue();
        foreach (['is_active' => false, 'billing_hold' => true] as $column => $value) {
            $this->endSession();
            $this->tenant->run(
                fn () => User::where('role', User::ADMIN)->update([
                    'is_active' => true,
                    'billing_hold' => false,
                    $column => $value,
                ]),
            );
            $this->withCookie(TrustedDevices::COOKIE, $token)->get('/admin')->assertRedirect('/login');
        }
    }

    public function test_a_wrong_code_lets_nobody_in(): void
    {
        $this->post('/login', ['login' => self::ADMIN_EMAIL, 'password' => self::PASSWORD]);
        $this->post('/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->get('/admin')->assertRedirect('/two-factor');
    }

    private function endSession(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        tenancy()->end();
    }
}
