<?php

namespace Tests\Feature\Agent;

use App\Models\CallLeg;
use App\Models\CallLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\Calls\CallRecorder;
use App\Telephony\CallEvent;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\AdminTestCase;

/** A live call: hold music, hold, transfer from agent to agent, and the Admin's details of every step. */
class LiveCallTest extends AdminTestCase
{
    private User $asha;

    private User $john;

    protected function setUp(): void
    {
        parent::setUp();
        $this->asha = $this->agent('Asha', '9100000001');
        $this->john = $this->agent('John', '9100000002');
        Carbon::setTestNow('2026-11-23 11:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function agent(string $name, string $phone): User
    {
        return User::create([
            'name' => $name,
            'role' => User::AGENT,
            'agent_code' => 'QA-'.$phone,
            'password' => 'agent-pass',
            'agent_kind' => 'human',
            'languages' => ['hi'],
            'phone_1' => $phone,
            'takes_incoming' => true,
            'is_active' => true,
            'locale' => 'en',
            'status' => 'available',
        ]);
    }

    /** The operator can hold and transfer (its address is saved in Settings). */
    private function operatorOn(int $status = 200): void
    {
        Setting::putSecret('call_control_url', 'https://203.0.113.10/control?do={action}&call={callid}&to={agent}&music={audio}');
        Http::fake(['203.0.113.10/*' => Http::response('ok', $status)]);
    }

    private function event(string $event, ?string $phone, array $more = []): CallLog
    {
        return app(CallRecorder::class)->record(
            new CallEvent(...$more + ['event' => $event, 'callId' => 'c-1', 'cli' => '9876500000', 'agentNumber' => $phone]),
            [],
        );
    }

    private function answeredByAsha(): CallLog
    {
        $this->event(CallEvent::DIAL, '9100000001');

        return $this->event(CallEvent::ATTENDED, '9100000001');
    }

    public function test_the_admin_uploads_hold_music(): void
    {
        Storage::fake('public');
        $path = $this->signIn()
            ->post(
                '/admin/call-flows/audio',
                ['audio' => UploadedFile::fake()->create('music.mp3', 200, 'audio/mpeg')],
                ['Accept' => 'application/json'],
            )
            ->assertOk()
            ->json('path');
        $this->signIn()
            ->put('/admin/call-flows/hold-music', ['path' => $path])
            ->assertSessionHas('success');
        $this->assertSame($path, Setting::get('hold_audio'));

        $this->signIn()->put('/admin/call-flows/hold-music', ['path' => 'call-flows/other/secret.mp3']);
        $this->assertNull(Setting::get('hold_audio'), 'only a file of this Admin');
        $this->signIn()->get('/admin/call-flows')->assertOk();
    }

    public function test_a_wrong_file_is_refused(): void
    {
        $this->signIn()
            ->postJson('/admin/call-flows/audio', ['audio' => UploadedFile::fake()->create('virus.php', 5, 'text/x-php')])
            ->assertUnprocessable();
    }

    public function test_hold_sends_the_music_to_the_operator_and_counts_the_seconds(): void
    {
        $this->operatorOn();
        Setting::put('hold_audio', 'call-flows/qa/music.mp3');
        $call = $this->answeredByAsha();

        Carbon::setTestNow('2026-11-23 11:01:00');
        $this->signIn($this->asha)
            ->postJson("/agent/live/{$call->id}/hold")
            ->assertOk();
        Http::assertSent(
            fn ($request) => str_contains($request->url(), 'do=hold') &&
                str_contains(urldecode($request->url()), 'call-flows/qa/music.mp3'),
        );
        $this->signIn($this->asha)->getJson('/agent/live')->assertJsonPath('call.on_hold', true);

        Carbon::setTestNow('2026-11-23 11:01:30');
        $this->signIn($this->asha)
            ->postJson("/agent/live/{$call->id}/resume")
            ->assertOk();
        $this->assertSame(30, CallLeg::firstOrFail()->hold_seconds);
    }

    public function test_a_live_call_is_transferred_and_every_step_is_kept(): void
    {
        $this->operatorOn();
        $call = $this->answeredByAsha();
        $this->signIn($this->asha)
            ->getJson('/agent/live/agents')
            ->assertJsonPath('0.name', 'John')
            ->assertJsonPath('0.on_call', false);

        Carbon::setTestNow('2026-11-23 11:03:00');
        $this->signIn($this->asha)
            ->postJson("/agent/live/{$call->id}/transfer", ['agent_id' => $this->john->id, 'note' => 'Wants a loan'])
            ->assertOk();
        Http::assertSent(
            fn ($request) => str_contains($request->url(), 'do=transfer') && str_contains($request->url(), 'to=9100000002'),
        );
        $this->signIn($this->asha)->getJson('/agent/live')->assertJsonPath('call', null);
        $this->signIn($this->john)
            ->getJson('/agent/live')
            ->assertJsonPath('call.from', 'Asha')
            ->assertJsonPath('call.note', 'Wants a loan');
        $this->assertSame($this->john->id, $call->lead->fresh()->assigned_to, 'the lead goes along');

        Carbon::setTestNow('2026-11-23 11:03:10');
        $this->event(CallEvent::ATTENDED, '9100000002');
        Carbon::setTestNow('2026-11-23 11:08:10');
        $this->event(CallEvent::POST, '9100000002', ['dialStatus' => 'Success']);

        $steps = $this->signIn()
            ->getJson("/admin/calls/{$call->id}/steps")
            ->assertOk()
            ->json('steps');
        $this->assertSame(
            [['Asha', 'first', 180], ['John', 'transfer', 300]],
            array_map(fn ($s) => [$s['agent'], $s['how'], $s['talk_seconds']], $steps),
        );
        $this->assertSame(['Asha', 'Wants a loan'], [$steps[1]['from'], $steps[1]['note']]);
        $this->signIn()->get('/admin/calls')->assertOk()->assertInertia(fn ($page) => $page->where('calls.data.0.transfers', 1));
        $this->assertCount(1, CallLog::all(), 'still one call');
    }

    public function test_an_unanswered_transfer_shows_no_talk_time(): void
    {
        $this->operatorOn();
        $call = $this->answeredByAsha();
        $this->signIn($this->asha)
            ->postJson("/agent/live/{$call->id}/transfer", ['agent_id' => $this->john->id])
            ->assertOk();
        $this->event(CallEvent::POST, '9100000002', ['dialStatus' => 'No Answer']);

        $leg = CallLeg::latest('id')->firstOrFail();
        $this->assertNull($leg->answered_at);
        $this->assertNotNull($leg->ended_at);
        $this->assertSame(0, $leg->talk_seconds);
    }

    public function test_nothing_is_written_when_the_operator_refuses(): void
    {
        $this->operatorOn(500);
        $call = $this->answeredByAsha();

        $this->signIn($this->asha)
            ->postJson("/agent/live/{$call->id}/transfer", ['agent_id' => $this->john->id])
            ->assertUnprocessable();

        $this->assertSame(1, CallLeg::count());
        $this->assertNull(CallLeg::firstOrFail()->ended_at);
    }

    public function test_hold_says_when_the_operator_is_not_connected(): void
    {
        $call = $this->answeredByAsha();

        $this->signIn($this->asha)
            ->postJson("/agent/live/{$call->id}/hold")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Hold and transfer are not connected to your operator yet. Please tell your Admin.');
        $this->signIn($this->asha)->getJson('/agent/live')->assertJsonPath('call.can_control', false);
    }

    public function test_only_the_agent_on_the_call_can_control_it(): void
    {
        $this->operatorOn();
        $call = $this->answeredByAsha();

        $this->signIn($this->john)
            ->postJson("/agent/live/{$call->id}/hold")
            ->assertUnprocessable();
        $this->signIn($this->john)
            ->postJson("/agent/live/{$call->id}/transfer", ['agent_id' => $this->john->id])
            ->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_a_busy_agent_on_a_break_or_switched_off_cannot_get_a_transfer(): void
    {
        $this->operatorOn();
        $call = $this->answeredByAsha();
        foreach ([['status' => 'break'], ['status' => 'available', 'is_active' => false]] as $state) {
            $this->john->update($state);
            $this->signIn($this->asha)
                ->postJson("/agent/live/{$call->id}/transfer", ['agent_id' => $this->john->id])
                ->assertUnprocessable();
        }
        $this->john->update(['is_active' => true]);
        $this->event(CallEvent::ATTENDED, '9100000002', ['callId' => 'c-2']);

        $this->signIn($this->asha)->getJson('/agent/live/agents')->assertJsonPath('0.on_call', true);
        $this->signIn($this->asha)
            ->postJson("/agent/live/{$call->id}/transfer", ['agent_id' => $this->john->id])
            ->assertUnprocessable();
    }

    public function test_a_call_reported_only_at_the_end_still_has_its_step(): void
    {
        $call = $this->event(CallEvent::POST, '9100000001', [
            'dialStatus' => 'Success',
            'startedAt' => Carbon::parse('2026-11-23 10:50:00'),
            'agentStartedAt' => Carbon::parse('2026-11-23 10:50:10'),
            'agentEndedAt' => Carbon::parse('2026-11-23 10:52:10'),
            'talkSeconds' => 120,
        ]);

        $this->assertSame(['Asha', 120], [$call->legs()->first()->agent_name, $call->legs()->first()->talk_seconds]);
    }

    public function test_settings_keep_the_operator_address_secret(): void
    {
        $form = [
            'operator' => 'vi',
            'work_start' => '10:00',
            'work_end' => '18:00',
            'lunch_minutes' => 30,
            'pt_amount' => 0,
            'pt_from' => 0,
            'facebook_verify_token' => 'x',
            'click_to_call_method' => 'GET',
            'call_control_method' => 'POST',
            'call_control_url' => 'https://203.0.113.10/c?a={action}',
        ];
        $this->signIn()->put('/admin/settings', $form)->assertSessionHasNoErrors();
        $this->assertSame('https://203.0.113.10/c?a={action}', Setting::secret('call_control_url'));
        $this->signIn()->get('/admin/settings')->assertOk()->assertDontSee('203.0.113.10');

        $this->signIn()
            ->put('/admin/settings', ['call_control_url' => 'https://127.0.0.1/c'] + $form)
            ->assertSessionHasErrors('call_control_url');
    }
}
