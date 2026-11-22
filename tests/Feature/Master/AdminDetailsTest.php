<?php

namespace Tests\Feature\Master;

use App\Models\Central\MasterAuditLog;
use App\Models\Central\TrustedDevice;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\AdminTestCase;

/** Master Admin → Admins: PIN code fills the state, and the Admin's password can be reset. */
class AdminDetailsTest extends AdminTestCase
{
    public function test_a_pin_code_gives_its_state(): void
    {
        Http::fake([
            'api.postalpincode.in/*' => Http::response([
                ['PostOffice' => [['District' => 'Jammu', 'State' => 'Jammu & Kashmir']]],
            ]),
        ]);

        $this->signInMaster()
            ->getJson('/master/pincode/180001')
            ->assertOk()
            ->assertJson(['state' => 'Jammu and Kashmir']);
    }

    public function test_an_unknown_pin_code_says_so(): void
    {
        Http::fake(['api.postalpincode.in/*' => Http::response([['PostOffice' => null]])]);

        $this->signInMaster()->getJson('/master/pincode/999999')->assertNotFound();
    }

    public function test_an_admin_cannot_use_master_screens(): void
    {
        $this->signIn()->get('/master/pincode/302001')->assertRedirect('/admin');
        $this->signIn()
            ->put('/master/admins/'.self::ADMIN.'/password', [
                'password' => 'hacked-123',
                'password_confirmation' => 'hacked-123',
            ])
            ->assertRedirect('/admin');
    }

    public function test_the_master_resets_an_admin_password(): void
    {
        $this->signInMaster();
        TrustedDevice::create([
            'token_hash' => str_repeat('a', 64),
            'scope' => 'tenant:'.self::ADMIN,
            'user_id' => 1,
            'expires_at' => now()->addDay(),
        ]);

        $this->put('/master/admins/'.self::ADMIN.'/password', [
            'password' => 'New-pass-99',
            'password_confirmation' => 'New-pass-99',
        ])->assertSessionHasNoErrors();

        $saved = $this->tenant->run(fn () => User::where('role', User::ADMIN)->value('password'));
        $this->assertTrue(Hash::check('New-pass-99', $saved));
        $this->assertSame(0, TrustedDevice::count(), 'trusted computers must log in again');
        $this->assertTrue(MasterAuditLog::where('action', 'admin_password_reset')->exists());

        $this->tenant->run(
            fn () => User::where('role', User::ADMIN)
                ->first()
                ->update(['password' => self::PASSWORD]),
        );
    }

    public function test_the_two_passwords_must_match(): void
    {
        $this->signInMaster()
            ->put('/master/admins/'.self::ADMIN.'/password', [
                'password' => 'New-pass-99',
                'password_confirmation' => 'other-pass',
            ])
            ->assertSessionHasErrors('password');
    }
}
