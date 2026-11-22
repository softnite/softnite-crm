<?php

namespace Tests\Feature\Admin;

use App\Models\CallFlow;
use App\Models\CallLog;
use App\Models\Group;
use App\Models\User;
use App\Models\VirtualNumber;
use App\Services\Calls\CallFlowRunner;
use App\Services\Calls\CallRecorder;
use App\Telephony\CallEvent;
use Illuminate\Support\Carbon;
use Tests\AdminTestCase;

/** Incoming calls: welcome → language → department → the right agents, in the right order. */
class CallFlowTest extends AdminTestCase
{
    private CallFlowRunner $runner;

    private Group $loans;

    private Group $cards;

    private User $hindi;

    private User $english;

    protected function setUp(): void
    {
        parent::setUp();
        $this->runner = app(CallFlowRunner::class);
        $this->loans = Group::create(['name' => 'Loans']);
        $this->cards = Group::create(['name' => 'Cards']);
        $this->hindi = $this->agent('Hindi agent', ['hi'], '9100000001');
        $this->english = $this->agent('English agent', ['en'], '9100000002');
        $this->loans->users()->attach([$this->english->id => ['position' => 0], $this->hindi->id => ['position' => 1]]);
        $this->cards->users()->attach([$this->english->id => ['position' => 0]]);
    }

    private function agent(string $name, array $languages, string $phone): User
    {
        return User::create([
            'name' => $name,
            'role' => User::AGENT,
            'agent_code' => 'QA-'.$phone,
            'password' => 'agent-pass',
            'agent_kind' => 'human',
            'languages' => $languages,
            'phone_1' => $phone,
            'takes_incoming' => true,
            'is_active' => true,
            'locale' => 'en',
            'status' => 'available',
        ]);
    }

    /** Key 1 English → a menu (1 Loans, 2 Cards); key 2 Hindi → Loans. */
    private function bankMenu(): array
    {
        $department = fn (string $key, string $label, Group $group, array $more = []) => $more + [
            'key' => $key,
            'label' => $label,
            'language' => null,
            'say' => "Press $key for $label",
            'audio' => null,
            'action' => 'department',
            'group_id' => $group->id,
            'campaign_id' => null,
            'menu' => null,
        ];

        return [
            'say' => '',
            'audio' => null,
            'options' => [
                [
                    'key' => '1',
                    'label' => 'English',
                    'language' => 'en',
                    'say' => 'Press 1 for English',
                    'audio' => null,
                    'action' => 'menu',
                    'group_id' => null,
                    'campaign_id' => null,
                    'menu' => [
                        'say' => 'Choose a department',
                        'audio' => null,
                        'options' => [$department('1', 'Loans', $this->loans), $department('2', 'Cards', $this->cards)],
                    ],
                ],
                $department('2', 'Hindi', $this->loans, ['language' => 'hi', 'say' => 'हिन्दी के लिए 2 दबाएँ']),
            ],
        ];
    }

    private function flow(array $more = []): CallFlow
    {
        $flow = CallFlow::create(
            $more + [
                'name' => 'Bank',
                'welcome_text' => 'Welcome to L&T Finance',
                'menu' => $this->bankMenu(),
                'is_active' => true,
            ],
        );
        VirtualNumber::create(['number' => '8000000001', 'direction' => 'in', 'call_flow_id' => $flow->id]);

        return $flow->fresh();
    }

    private function form(CallFlow $flow, array $changes = []): array
    {
        return $changes + [
            'name' => $flow->name,
            'is_active' => true,
            'welcome_text' => 'Welcome',
            'welcome_language' => 'en',
            'closed_action' => 'callback',
            'menu' => $this->bankMenu(),
            'number_ids' => [],
        ];
    }

    public function test_the_caller_hears_the_welcome_and_the_languages(): void
    {
        $this->flow();
        $step = $this->runner->next('8000000001');

        $this->assertSame('menu', $step['step']);
        $this->assertSame(
            ['Welcome to L&T Finance', 'Press 1 for English', 'हिन्दी के लिए 2 दबाएँ'],
            array_column($step['say'], 'text'),
        );
        $this->assertSame(['en', 'en', 'hi'], array_column($step['say'], 'language'));
    }

    public function test_hindi_rings_the_hindi_agent(): void
    {
        $this->flow();
        $step = $this->runner->next('8000000001', '2');

        $this->assertSame(['connect', 'Loans', 'hi'], [$step['step'], $step['department'], $step['language']]);
        $this->assertSame([$this->hindi->id], array_column($step['agents'], 'id'));
        $this->assertSame(['9100000001'], $step['agents'][0]['phones']);
    }

    public function test_a_second_menu_leads_to_the_department(): void
    {
        $this->flow();
        $this->assertSame(['Loans', 'Cards'], array_column($this->runner->next('8000000001', '1')['keys'], 'label'));
        $this->assertSame('Cards', $this->runner->next('8000000001', '12')['department']);
    }

    public function test_a_wrong_key_repeats_the_menu_without_the_welcome(): void
    {
        $this->flow();
        $step = $this->runner->next('8000000001', '9');

        $this->assertTrue($step['wrong_key']);
        $this->assertNotContains('Welcome to L&T Finance', array_column($step['say'], 'text'));
        $this->assertSame('connect', $this->runner->next('8000000001', '92')['step'], 'a right key after a wrong one works');
    }

    public function test_agents_on_a_break_or_switched_off_do_not_ring(): void
    {
        $this->flow();
        $this->english->update(['status' => 'break']);
        $this->assertSame([], $this->runner->next('8000000001', '12')['agents']);
    }

    public function test_several_agents_ring_in_the_chosen_order(): void
    {
        $this->assertSame([$this->english->id, $this->hindi->id], $this->loans->users->pluck('id')->all());
        $flow = $this->flow(['menu' => null, 'group_id' => $this->loans->id]);

        $this->assertSame([$this->english->id, $this->hindi->id], array_column($this->runner->run($flow)['agents'], 'id'));
    }

    public function test_a_known_caller_first_rings_the_same_agent(): void
    {
        $flow = $this->flow(['menu' => null, 'group_id' => $this->loans->id]);
        CallLog::create([
            'call_id' => 'old-1',
            'direction' => 'in',
            'last_event' => 'post',
            'cli' => '9876500000',
            'agent_id' => $this->hindi->id,
            'is_missed' => false,
            'started_at' => now(),
        ]);

        $this->assertSame($this->hindi->id, $this->runner->run($flow, '', '9876500000')['agents'][0]['id']);
        $this->assertSame($this->english->id, $this->runner->run($flow, '', '9876500009')['agents'][0]['id']);
    }

    public function test_taking_turns_rings_the_agent_who_waited_longest(): void
    {
        $this->loans->update(['ring_strategy' => 'rotate']);
        $flow = $this->flow(['menu' => null, 'group_id' => $this->loans->id]);
        CallLog::create([
            'call_id' => 'old-2',
            'direction' => 'in',
            'last_event' => 'post',
            'agent_id' => $this->english->id,
            'is_missed' => false,
            'started_at' => now(),
        ]);

        $this->assertSame($this->hindi->id, $this->runner->run($flow)['agents'][0]['id']);
    }

    public function test_outside_working_hours_the_closed_message_plays(): void
    {
        $flow = $this->flow([
            'hours' => ['mon' => ['10:00', '18:00'], 'sun' => null],
            'closed_text' => 'We are closed',
            'closed_action' => 'voicemail',
        ]);

        $evening = $this->runner->run($flow, '', null, Carbon::parse('2026-11-23 18:30', 'Asia/Kolkata')); // Monday
        $this->assertSame(
            ['closed', 'voicemail', 'We are closed'],
            [$evening['step'], $evening['then'], $evening['say'][0]['text']],
        );
        $this->assertSame('menu', $this->runner->run($flow, '', null, Carbon::parse('2026-11-23 11:00', 'Asia/Kolkata'))['step']);
        $this->assertSame(
            'closed',
            $this->runner->run($flow, '', null, Carbon::parse('2026-11-22 11:00', 'Asia/Kolkata'))['step'],
        ); // Sunday
    }

    public function test_a_number_without_a_flow_rings_its_department(): void
    {
        VirtualNumber::create(['number' => '8000000002', 'direction' => 'in', 'group_id' => $this->cards->id]);

        $this->assertSame('Cards', $this->runner->next('8000000002')['department']);
        $this->assertSame('none', $this->runner->next('8000000999')['step']);
    }

    public function test_the_admin_saves_a_flow_and_its_number(): void
    {
        $flow = CallFlow::create(['name' => 'New']);
        $number = VirtualNumber::create(['number' => '8000000003', 'direction' => 'in']);

        $this->signIn()
            ->put("/admin/call-flows/{$flow->id}", $this->form($flow, ['number_ids' => [$number->id]]))
            ->assertSessionHasNoErrors();

        $this->assertSame($flow->id, $number->fresh()->call_flow_id);
        $this->assertSame('Cards', $this->runner->next('8000000003', '12')['department']);
        $this->signIn()
            ->get("/admin/call-flows/{$flow->id}")
            ->assertOk();
        $this->signIn()
            ->getJson("/admin/call-flows/{$flow->id}/try?keys=2")
            ->assertJsonPath('department', 'Loans');
    }

    public function test_a_wrong_menu_is_refused(): void
    {
        $flow = CallFlow::create(['name' => 'New']);
        $twice = $this->bankMenu();
        $twice['options'][1]['key'] = '1';
        $noDepartment = $this->bankMenu();
        $noDepartment['options'][1]['group_id'] = null;

        foreach ([$twice, $noDepartment] as $menu) {
            $this->signIn()
                ->put("/admin/call-flows/{$flow->id}", $this->form($flow, ['menu' => $menu]))
                ->assertSessionHasErrors('menu');
        }
        $this->assertNull($flow->fresh()->menu);
    }

    public function test_an_outgoing_or_released_number_cannot_join_a_flow(): void
    {
        $flow = CallFlow::create(['name' => 'New']);
        $out = VirtualNumber::create(['number' => '8000000004', 'direction' => 'out']);

        $this->signIn()
            ->put("/admin/call-flows/{$flow->id}", $this->form($flow, ['number_ids' => [$out->id]]))
            ->assertSessionHasErrors('number_ids.0');
    }

    public function test_the_operator_asks_for_the_next_step(): void
    {
        $this->flow();
        $token = $this->tenant->webhook_token;
        $this->startNewRequest();

        $this->getJson("/hooks/ivr/$token?number=918000000001&caller=9876500000&keys=2")
            ->assertOk()
            ->assertJsonPath('agents.0.phones.0', '9100000001');
        $this->getJson('/hooks/ivr/wrong-token?number=8000000001')->assertNotFound();
        config(['crm.vi_allowed_ips' => ['203.0.113.9']]);
        $this->getJson("/hooks/ivr/$token?number=8000000001")->assertForbidden();
    }

    public function test_the_live_server_never_accepts_unknown_senders(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['crm.vi_allowed_ips' => []]);
        $this->getJson("/hooks/ivr/{$this->tenant->webhook_token}?number=8000000001")->assertForbidden();
        $this->getJson("/hooks/vi/{$this->tenant->webhook_token}/missed?callid=1")->assertForbidden();
    }

    public function test_a_call_remembers_the_department_and_language(): void
    {
        $this->flow();
        $log = app(CallRecorder::class)->record(
            new CallEvent(event: CallEvent::MISSED, callId: 'c-1', dni: '8000000001', cli: '9876500000', dtmf: '2'),
            [],
        );

        $this->assertSame([$this->loans->id, 'hi', 'hi'], [$log->group_id, $log->language, $log->lead->language]);
    }

    public function test_a_department_keeps_its_agents_in_order(): void
    {
        $this->signIn()
            ->post('/admin/groups', [
                'name' => 'Support',
                'ring_strategy' => 'in_order',
                'ring_seconds' => 15,
                'no_answer' => 'department',
                'fallback_group_id' => $this->cards->id,
                'sticky_agent' => true,
                'agent_ids' => [$this->hindi->id, $this->english->id],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(
            [$this->hindi->id, $this->english->id],
            Group::where('name', 'Support')->firstOrFail()->users->pluck('id')->all(),
        );
        $this->signIn()->delete("/admin/groups/{$this->cards->id}");
        $this->assertSame('callback', Group::where('name', 'Support')->value('no_answer'));
        foreach (['/admin/groups', '/admin/call-flows', '/admin/numbers', '/admin/agents'] as $screen) {
            $this->signIn()->get($screen)->assertOk();
        }
    }
}
