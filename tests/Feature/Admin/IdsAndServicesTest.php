<?php

namespace Tests\Feature\Admin;

use App\Models\AgentService;
use App\Models\Partner;
use App\Models\PartnerService;
use App\Models\SalaryProfile;
use App\Models\Signup;
use App\Models\User;
use App\Models\VirtualNumber;
use Illuminate\Support\Facades\DB;
use Tests\AdminTestCase;

/** Services, agent IDs, partner IDs, sub-admin menus and registrations from the website (requirements.pdf p. 1-2). */
class IdsAndServicesTest extends AdminTestCase
{
    private function agentForm(array $changes = []): array
    {
        return $changes + [
            'name' => 'Ravi',
            'role' => User::AGENT,
            'agent_code' => 'QA-R1',
            'password' => 'agent-pass',
            'agent_kind' => 'ai',
            'languages' => ['hi'],
            'locale' => 'en',
            'is_active' => true,
        ];
    }

    private function partnerForm(array $changes = []): array
    {
        return $changes + [
            'code' => 'P001',
            'name' => 'Acme',
            'is_active' => true,
            'agent_ids' => [],
            'service_ids' => [],
            'number_ids' => [],
        ];
    }

    private function agent(string $code = 'QA-R1'): User
    {
        $this->signIn()
            ->post('/admin/agents', $this->agentForm(['agent_code' => $code]))
            ->assertSessionHasNoErrors();

        return User::where('agent_code', $code)->firstOrFail();
    }

    public function test_a_service_in_use_is_locked(): void
    {
        $this->signIn()
            ->post('/admin/services/agent', ['name' => 'Tele sales', 'grade' => 'A', 'price' => 18000])
            ->assertSessionHasNoErrors();
        $this->signIn()
            ->post('/admin/services/agent', ['name' => 'Tele sales', 'grade' => 'A', 'price' => 20000])
            ->assertSessionHasErrors('grade');
        $service = AgentService::firstOrFail();
        $this->signIn()
            ->put("/admin/services/agent/{$service->id}", ['name' => 'Tele sales', 'grade' => 'A', 'price' => 19000])
            ->assertSessionHasNoErrors();

        $this->signIn()
            ->post('/admin/agents', $this->agentForm(['agent_service_id' => $service->id]))
            ->assertSessionHasNoErrors();
        $this->signIn()
            ->put("/admin/services/agent/{$service->id}", ['name' => 'X', 'grade' => 'B', 'price' => 1])
            ->assertSessionHas('error');
        $this->signIn()
            ->delete("/admin/services/agent/{$service->id}")
            ->assertSessionHas('error');
        $this->assertSame('19000.00', $service->fresh()->price);
        $this->assertSame('19000.00', SalaryProfile::firstOrFail()->monthly_salary, 'the price is the salary');
    }

    public function test_a_partner_service_has_its_own_price_and_locks_with_a_partner(): void
    {
        $service = AgentService::create(['name' => 'Support', 'grade' => 'B', 'price' => 15000]);
        $this->signIn()
            ->post('/admin/services/partner', ['agent_service_id' => $service->id, 'price' => 22000])
            ->assertSessionHasNoErrors();
        $sold = PartnerService::firstOrFail();
        $this->signIn()
            ->post('/admin/partners', $this->partnerForm(['service_ids' => [$sold->id]]))
            ->assertSessionHasNoErrors();

        $this->signIn()
            ->put("/admin/services/partner/{$sold->id}", ['price' => 1])
            ->assertSessionHas('error');
        $this->assertSame('22000.00', $sold->fresh()->price);
        foreach (['agent', 'partner'] as $kind) {
            $this->signIn()
                ->get("/admin/services/export/$kind")
                ->assertOk()
                ->assertDownload();
        }
    }

    public function test_aadhaar_and_account_are_encrypted_and_never_sent_in_full(): void
    {
        $this->signIn()
            ->post(
                '/admin/agents',
                $this->agentForm([
                    'aadhaar' => '123412341234',
                    'account_number' => '9988776655',
                    'pan' => 'abcde1234f',
                    'ifsc' => 'icic0001234',
                    'pincode' => '302001',
                ]),
            )
            ->assertSessionHasNoErrors();
        $agent = User::where('agent_code', 'QA-R1')->firstOrFail();

        $this->assertSame('123412341234', $agent->aadhaar);
        $this->assertStringNotContainsString(
            '1234',
            (string) DB::connection('tenant')->table('users')->where('id', $agent->id)->value('aadhaar'),
        );
        $this->assertSame('ABCDE1234F', $agent->salaryProfile->pan);
        $this->signIn()->get('/admin/agents')->assertOk()->assertDontSee('123412341234')->assertDontSee('9988776655');

        $this->signIn()
            ->put("/admin/agents/{$agent->id}", $this->agentForm(['password' => '']))
            ->assertSessionHasNoErrors();
        $this->assertSame('123412341234', $agent->fresh()->aadhaar, 'an empty box keeps the saved one');
        $this->signIn()->get('/admin/agents/export')->assertOk()->assertDownload();
    }

    public function test_a_number_is_with_one_agent_or_one_partner(): void
    {
        $number = VirtualNumber::create(['number' => '9876500001', 'direction' => 'out']);
        $this->signIn()
            ->post('/admin/agents', $this->agentForm(['number_ids' => [$number->id]]))
            ->assertSessionHasNoErrors();

        $this->signIn()
            ->post('/admin/agents', $this->agentForm(['agent_code' => 'QA-R2', 'number_ids' => [$number->id]]))
            ->assertSessionHasErrors('number_ids');
        $this->assertFalse(User::where('agent_code', 'QA-R2')->exists(), 'nothing is half saved');
        $this->signIn()
            ->post('/admin/partners', $this->partnerForm(['number_ids' => [$number->id]]))
            ->assertSessionHasErrors('number_ids');
        $this->assertSame(0, Partner::count());
    }

    public function test_an_agent_works_for_one_partner(): void
    {
        $agent = $this->agent();
        $this->signIn()
            ->post('/admin/partners', $this->partnerForm(['agent_ids' => [$agent->id]]))
            ->assertSessionHasNoErrors();
        $partner = Partner::firstOrFail();
        $this->assertSame($partner->id, $agent->fresh()->partner_id);
        $this->signIn()
            ->post('/admin/partners', $this->partnerForm(['code' => 'P002', 'name' => 'Beta', 'agent_ids' => [$agent->id]]))
            ->assertSessionHasErrors('agent_ids.0');

        $this->signIn()
            ->put("/admin/partners/{$partner->id}", $this->partnerForm())
            ->assertSessionHasNoErrors();
        $this->assertNull($agent->fresh()->partner_id);
        $this->signIn()->get('/admin/partners')->assertOk();
        $this->signIn()->get('/admin/partners/export')->assertOk()->assertDownload();
    }

    public function test_a_portal_login_is_switched_off_and_gets_a_new_password(): void
    {
        $this->signIn()->post('/admin/partners', $this->partnerForm());
        $partner = Partner::firstOrFail();
        $this->signIn()
            ->post("/admin/partners/{$partner->id}/logins", [
                'name' => 'Meera',
                'email' => 'meera@acme.test',
                'password' => 'portal-pass',
            ])
            ->assertSessionHasNoErrors();
        $login = User::where('email', 'meera@acme.test')->firstOrFail();
        $before = $login->password;

        $this->signIn()->put("/admin/partners/logins/{$login->id}", ['password' => 'new-pass-99']);
        $this->signIn()->put("/admin/partners/logins/{$login->id}", ['is_active' => false]);
        $this->assertNotSame($before, $login->fresh()->password);
        $this->signIn($login->fresh())->get('/partner')->assertRedirect('/login');
        $this->signIn()
            ->put("/admin/partners/logins/{$this->admin->id}", ['password' => 'hack-pass-1'])
            ->assertNotFound();
    }

    public function test_a_sub_admin_opens_only_the_given_menus(): void
    {
        $this->signIn()
            ->post('/admin/agents', [
                'name' => 'Sub',
                'role' => User::SUB_ADMIN,
                'email' => 'sub@qa.test',
                'password' => 'sub-pass-1',
                'agent_kind' => 'human',
                'locale' => 'en',
                'is_active' => true,
                'mobile' => '9000000009',
                'menus' => ['leads', 'partners'],
            ])
            ->assertSessionHasNoErrors();
        $sub = User::where('email', 'sub@qa.test')->firstOrFail();

        $this->signIn($sub)->get('/admin')->assertOk();
        $this->signIn($sub)->get('/admin/leads')->assertOk();
        $this->signIn($sub)->get('/admin/partners')->assertOk();
        foreach (
            [
                '/admin/calls',
                '/admin/payroll',
                '/admin/agents',
                '/admin/settings',
                '/admin/wallet',
                '/admin/plan',
                '/admin/services',
            ] as $url
        ) {
            $this->signIn($sub)->get($url)->assertRedirect('/admin');
        }
        $this->signIn($sub)
            ->post('/admin/services/agent', ['name' => 'X', 'grade' => 'A', 'price' => 1])
            ->assertRedirect('/admin');
        $this->assertSame(0, AgentService::count());
    }

    public function test_a_sub_admin_cannot_make_itself_stronger(): void
    {
        $sub = User::create([
            'name' => 'Sub',
            'role' => User::SUB_ADMIN,
            'email' => 'sub2@qa.test',
            'password' => 'sub-pass-1',
            'is_active' => true,
            'locale' => 'en',
            'menus' => ['agents'],
        ]);

        $this->signIn($sub)
            ->put("/admin/agents/{$sub->id}", [
                'name' => 'Sub',
                'role' => User::AGENT,
                'agent_code' => 'X1',
                'agent_kind' => 'ai',
                'languages' => ['hi'],
                'locale' => 'en',
                'menus' => ['payroll'],
            ])
            ->assertForbidden();
        $this->assertSame(['agents'], $sub->fresh()->menus);
    }

    public function test_website_registrations_get_a_status_with_a_remark(): void
    {
        $this->startNewRequest();
        $this->post('/site/'.self::ADMIN.'/join', [
            'type' => 'partner',
            'name' => 'Acme',
            'mobile' => '9876500000',
            'state' => 'Kerala',
            'agents_needed' => 5,
            'languages' => ['ml'],
        ])->assertSessionHasNoErrors();
        tenancy()->initialize($this->tenant);
        $signup = Signup::firstOrFail();
        $this->assertSame(['open', 5], [$signup->status, $signup->agents_needed]);

        $this->signIn()
            ->put("/admin/requests/{$signup->id}", ['status' => 'registered'])
            ->assertSessionHasErrors('remark');
        $this->signIn()
            ->put("/admin/requests/{$signup->id}", ['status' => 'rescheduled', 'remark' => 'Call later'])
            ->assertSessionHasErrors('follow_up_at');
        $this->signIn()
            ->put("/admin/requests/{$signup->id}", ['status' => 'joined', 'remark' => 'x'])
            ->assertSessionHasErrors('status');
        $this->signIn()
            ->put("/admin/requests/{$signup->id}", [
                'status' => 'rescheduled',
                'remark' => 'Call later',
                'follow_up_at' => now()->addHour()->toDateTimeString(),
            ])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, Signup::due()->count());

        $this->travel(2)->hours();
        $this->assertSame(1, Signup::due()->count());
        $this->signIn()
            ->get('/admin/requests?type=partner&search=Acme')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('requests.data', 1)->where('due', 1));
        $this->signIn()->get('/admin/requests/export?type=partner')->assertOk()->assertDownload();
    }
}
