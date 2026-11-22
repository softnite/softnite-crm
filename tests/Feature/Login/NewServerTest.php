<?php

namespace Tests\Feature\Login;

use App\Models\User;
use App\Support\TwoFactor;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\AdminTestCase;

/** A new live server: the Master login is made by a command and must get an own password at once. */
class NewServerTest extends AdminTestCase
{
    public function test_the_command_makes_a_master_with_a_one_time_password(): void
    {
        $this->startNewRequest();
        $this->assertSame(0, Artisan::call('crm:create-master', ['email' => 'CRM@softnite.test']));
        preg_match('/Password: (\S+)/', Artisan::output(), $found);
        $master = User::where('email', 'crm@softnite.test')->firstOrFail();

        $this->assertTrue(Hash::check($found[1], $master->password));
        $this->actingAs($master)
            ->withSession(['auth_scope' => 'central'])
            ->get('/master')
            ->assertRedirect('/account');
        $this->put('/account', [
            'current_password' => $found[1],
            'password' => 'My-own-pass-1',
            'password_confirmation' => 'My-own-pass-1',
        ])->assertSessionHasNoErrors();
        $this->get('/master')->assertOk();
    }

    public function test_the_login_of_an_admin_cannot_become_master(): void
    {
        $this->startNewRequest();
        $this->assertSame(1, Artisan::call('crm:create-master', ['email' => self::ADMIN_EMAIL]));
    }

    public function test_the_security_check_finds_test_settings(): void
    {
        $this->startNewRequest();
        $this->assertSame(1, Artisan::call('crm:security-check'));
        $output = Artisan::output();
        foreach (
            ['APP_ENV must be production', 'qa: admin@qa.test has a test password', 'Master master@qa.test has no 2-step'] as $line
        ) {
            $this->assertStringContainsString($line, $output);
        }
    }

    public function test_two_step_verification_cannot_be_moved_without_the_password(): void
    {
        TwoFactor::enable($this->admin, TwoFactor::newSecret());
        $this->signIn()->post('/account/two-factor')->assertForbidden();
        TwoFactor::disable($this->admin);
        $this->signIn()->post('/account/two-factor')->assertRedirect();
    }

    public function test_every_page_has_the_security_headers(): void
    {
        $this->signIn()
            ->get('/admin')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
