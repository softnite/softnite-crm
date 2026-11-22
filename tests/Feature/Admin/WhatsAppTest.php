<?php

namespace Tests\Feature\Admin;

use App\Models\LeaveRequest;
use App\Models\Partner;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsAppMessage;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\AdminTestCase;

/** Admin → WhatsApp with pretend answers of Meta (no real account is used). */
class WhatsAppTest extends AdminTestCase
{
    private const SETTINGS = [
        'enabled' => true,
        'phone_number_id' => '1234567890',
        'waba_id' => '9876543210',
        'token' => 'EAA-test',
        'template' => 'crm_alert',
        'language' => 'en',
        'kinds' => ['leave'],
    ];

    private User $asha;

    protected function setUp(): void
    {
        parent::setUp();
        $partner = Partner::create(['code' => 'P1', 'name' => 'Acme', 'mobile' => '9811111111']);
        $this->asha = $this->person('asha@qa.test', User::AGENT, $partner, '9822222222');
        $this->person('login@acme.test', User::PARTNER, $partner, null);
    }

    private function person(string $email, string $role, Partner $partner, ?string $mobile): User
    {
        return User::create([
            'name' => ucfirst(strtok($email, '@')),
            'role' => $role,
            'email' => $email,
            'password' => 'portal-pass',
            'partner_id' => $partner->id,
            'mobile' => $mobile,
            'agent_kind' => 'human',
            'is_active' => true,
            'locale' => 'en',
        ]);
    }

    private function save(array $more = [])
    {
        return $this->signIn($this->admin)->put('/admin/whatsapp', $more + self::SETTINGS);
    }

    private function askLeave(): void
    {
        $this->signIn($this->asha)->post('/agent/leave', [
            'from_date' => now()->addDay()->toDateString(),
            'to_date' => now()->addDay()->toDateString(),
            'kind' => 'paid',
            'reason' => 'Wedding',
        ])->assertSessionHasNoErrors();
    }

    public function test_the_token_is_stored_encrypted_and_never_sent_back(): void
    {
        $this->save()->assertSessionHasNoErrors();

        $this->assertNotSame('EAA-test', Setting::get('whatsapp_token'));
        $this->assertSame('EAA-test', Setting::secret('whatsapp_token'));
        $this->signIn($this->admin)
            ->get('/admin/whatsapp')
            ->assertDontSee('EAA-test')
            ->assertInertia(fn ($page) => $page->where('settings.token_saved', true)->missing('settings.token'));
        // An empty box keeps the saved token
        $this->save(['token' => ''])->assertSessionHasNoErrors();
        $this->assertSame('EAA-test', Setting::secret('whatsapp_token'));
    }

    public function test_switching_on_needs_everything(): void
    {
        $this->save(['phone_number_id' => '', 'token' => '', 'template' => ''])->assertSessionHasErrors(['phone_number_id', 'token', 'template']);
        $this->save(['template' => 'Bad Name!'])->assertSessionHasErrors('template');
        $this->save(['kinds' => ['unknown']])->assertSessionHasErrors('kinds.0');
        $this->save(['enabled' => false, 'phone_number_id' => '', 'token' => '', 'template' => ''])->assertSessionHasNoErrors();
    }

    public function test_a_leave_request_reaches_the_partner_and_the_answer_the_agent(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
        $this->save();
        $this->askLeave();
        LeaveRequest::firstOrFail()->update(['status' => 'approved']);
        $this->signIn($this->admin)->get('/admin/whatsapp')->assertOk(); // the waiting messages go out after a page

        $this->assertSame(
            [['9811111111', 'sent'], ['9822222222', 'sent']],
            WhatsAppMessage::orderBy('id')->get()->map(fn ($m) => [$m->phone, $m->status])->all(),
        );
        Http::assertSent(
            fn (Request $r) => $r->url() === 'https://graph.facebook.com/v21.0/1234567890/messages' &&
                $r->hasHeader('Authorization', 'Bearer EAA-test') &&
                $r['to'] === '919811111111' &&
                $r['template']['name'] === 'crm_alert' &&
                $r['template']['components'][0]['parameters'][0]['text'] === 'Login',
        );
    }

    public function test_only_the_chosen_kinds_are_sent(): void
    {
        Http::fake();
        $this->save(['kinds' => ['payslip']]);
        $this->askLeave();
        $this->save(['enabled' => false, 'kinds' => ['leave']]);
        $this->askLeave2();

        Http::assertNothingSent();
        $this->assertSame(0, WhatsAppMessage::count());
    }

    private function askLeave2(): void
    {
        LeaveRequest::query()->delete();
        $this->askLeave();
    }

    public function test_a_failed_message_is_listed_with_the_reason_and_stops_nothing(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['code' => 190]], 401)]);
        $this->save();
        $this->askLeave();

        $message = WhatsAppMessage::firstOrFail();
        $this->assertSame('failed', $message->status);
        $this->assertStringContainsString('token', $message->error);
        $this->assertSame(1, LeaveRequest::count());
    }

    public function test_check_tells_what_is_wrong_with_the_template(): void
    {
        $template = ['name' => 'crm_alert', 'language' => 'en', 'status' => 'APPROVED', 'components' => [['type' => 'BODY', 'text' => 'Hi {{1}}']]];
        $answers = Http::sequence()
            ->push(['data' => []])
            ->push(['data' => [$template]])
            ->push(['data' => [['components' => [['type' => 'BODY', 'text' => '{{1}} {{2}}']], 'status' => 'PENDING'] + $template]])
            ->push(['data' => [['components' => [['type' => 'BODY', 'text' => '{{1}} {{2}}']]] + $template]]);
        Http::fake([
            'graph.facebook.com/v21.0/9876543210/*' => $answers,
            'graph.facebook.com/v21.0/1234567890*' => Http::response(['display_phone_number' => '+91 98', 'verified_name' => 'Acme']),
        ]);
        $this->save();
        $check = fn () => $this->signIn($this->admin)->post('/admin/whatsapp/check');

        $this->assertStringContainsString('not in this WhatsApp account', $check()->getSession()->get('error'));
        $this->assertStringContainsString('must have 2 variables, it has 1', $check()->getSession()->get('error'));
        $this->assertStringContainsString('not approved', $check()->getSession()->get('error'));
        $this->assertStringContainsString('Connected to +91 98 (Acme). The template is approved.', $check()->getSession()->get('success'));
    }

    public function test_test_message(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
        $send = fn (string $phone) => $this->signIn($this->admin)->post('/admin/whatsapp/test', ['phone' => $phone]);
        $send('9833333333')->assertSessionHas('error');
        $this->save();
        $send('123')->assertSessionHasErrors('phone');
        $send('9833333333')->assertSessionHas('success');
        Http::assertSentCount(1);
    }

    public function test_only_the_admin_opens_it(): void
    {
        $sub = $this->person('sub@qa.test', User::SUB_ADMIN, Partner::firstOrFail(), null);
        $sub->update(['menus' => ['leads', 'notices']]);
        $this->signIn($sub)->get('/admin/whatsapp')->assertRedirect();
        $this->signIn($this->asha)->get('/admin/whatsapp')->assertRedirect();
    }
}
