<?php

namespace Tests\Feature;

use App\Models\Central\GroupCallUsage;
use App\Models\Central\PlatformSetting;
use App\Models\Central\Tenant;
use App\Models\ChatGroup;
use App\Models\GroupCall;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\AdminTestCase;

/** Group video calls with a pretend LiveKit server: who may come in, passes, money, minutes, closed browsers. */
class GroupCallTest extends AdminTestCase
{
    private const SECRET = 'livekit-test-secret';

    private Partner $partner;

    private User $login;

    private User $asha;

    private User $john;

    private User $stranger;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['project.livekit.test/*' => Http::response([])]);
        $this->liveKit();
        $this->tenant->update(['video_enabled' => true, 'price_group_video' => 2, 'wallet_balance' => 100]);
        $this->partner = Partner::create(['code' => 'P1', 'name' => 'Acme']);
        $this->login = $this->person('login@acme.test', User::PARTNER, $this->partner);
        $this->asha = $this->person('asha@qa.test', User::AGENT, $this->partner);
        $this->john = $this->person('john@qa.test', User::AGENT, $this->partner);
        $this->stranger = $this->person('stranger@qa.test', User::AGENT, null);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function liveKit(int $limit = 5000): void
    {
        PlatformSetting::put('livekit_url', 'wss://project.livekit.test');
        PlatformSetting::put('livekit_api_key', 'APIkey');
        PlatformSetting::put('livekit_api_secret', self::SECRET, secret: true);
        PlatformSetting::put('livekit_monthly_minutes', $limit);
    }

    private function person(string $email, string $role, ?Partner $partner): User
    {
        return User::create([
            'name' => ucfirst(strtok($email, '@')),
            'role' => $role,
            'email' => $email,
            'password' => 'portal-pass',
            'partner_id' => $partner?->id,
            'agent_kind' => 'human',
            'is_active' => true,
            'locale' => 'en',
        ]);
    }

    private function group(): ChatGroup
    {
        $group = ChatGroup::create(['partner_id' => $this->partner->id, 'name' => 'Team']);
        $group->setMembers([$this->asha->id, $this->john->id]);

        return $group;
    }

    private function start(User $by, array $who): TestResponse
    {
        return $this->signIn($by)->postJson('/group-video', $who);
    }

    private function ask(User $by, GroupCall $call, string $what): TestResponse
    {
        return $this->signIn($by)->postJson("/group-video/{$call->id}/$what");
    }

    private function callOfThree(): GroupCall
    {
        $this->start($this->login, ['group_id' => $this->group()->id])->assertOk();
        $call = GroupCall::firstOrFail();
        foreach ([$this->login, $this->asha, $this->john] as $person) {
            $this->ask($person, $call, 'join')->assertOk();
        }

        return $call->refresh();
    }

    /** Everybody's screen tells every 20 seconds that it is still there. */
    private function talk(GroupCall $call, array $people, int $seconds): void
    {
        for ($passed = 0; $passed < $seconds; $passed += 20) {
            Carbon::setTestNow(now()->addSeconds(min(20, $seconds - $passed)));
            foreach ($people as $person) {
                $this->ask($person, $call, 'seen')->assertOk();
            }
        }
    }

    private function balance(): float
    {
        return (float) Tenant::findOrFail(self::ADMIN)->wallet_balance;
    }

    public function test_the_whole_chat_group_is_invited(): void
    {
        $this->start($this->login, ['group_id' => $this->group()->id])->assertOk()->assertJsonPath('title', 'Team');
        $call = GroupCall::firstOrFail();
        $this->assertSame(3, $call->people()->count());

        // Rings only when somebody is really in it
        $this->signIn($this->asha)->getJson('/video/incoming')->assertJsonPath('group', null);
        $this->ask($this->login, $call, 'join')->assertOk();
        $this->signIn($this->asha)
            ->getJson('/video/incoming')
            ->assertJsonPath('group.title', 'Team')
            ->assertJsonPath('group.from', 'Login');
        $this->signIn($this->stranger)->getJson('/video/incoming')->assertJsonPath('group', null);
        $this->ask($this->asha, $call, 'decline')->assertOk();
        $this->signIn($this->asha)->getJson('/video/incoming')->assertJsonPath('group', null);
    }

    public function test_who_may_start_and_whom_they_may_call(): void
    {
        $this->start($this->asha, ['user_ids' => [$this->john->id]])->assertForbidden();
        $this->start($this->login, ['user_ids' => [$this->asha->id, $this->stranger->id]])->assertForbidden();
        $this->start($this->login, ['user_ids' => []])->assertUnprocessable();
        $other = $this->person('o@beta.test', User::PARTNER, Partner::create(['code' => 'P2', 'name' => 'Beta']));
        $this->start($other, ['group_id' => $this->group()->id])->assertNotFound();
        $this->start($this->admin, ['user_ids' => [$this->asha->id, $this->stranger->id]])->assertOk();
    }

    public function test_the_pass_is_for_one_room_one_person_and_rightly_signed(): void
    {
        $this->start($this->login, ['group_id' => $this->group()->id]);
        $call = GroupCall::firstOrFail();
        $answer = $this->ask($this->asha, $call, 'join')->assertOk()->json();

        $this->assertSame('wss://project.livekit.test', $answer['url']);
        [$head, $body, $signature] = explode('.', $answer['token']);
        $right = rtrim(strtr(base64_encode(hash_hmac('sha256', "$head.$body", self::SECRET, true)), '+/', '-_'), '=');
        $this->assertSame($right, $signature);
        $claims = json_decode(base64_decode(strtr($body, '-_', '+/')), true);
        $this->assertSame(['APIkey', "u{$this->asha->id}", 'Asha'], [$claims['iss'], $claims['sub'], $claims['name']]);
        $this->assertSame([$call->room, true], [$claims['video']['room'], $claims['video']['roomJoin']]);
        $this->assertLessThanOrEqual(600, $claims['exp'] - now()->timestamp);
        $this->assertStringNotContainsString(self::SECRET, $answer['token']);
    }

    public function test_only_invited_people_come_in(): void
    {
        $call = $this->callOfThree();
        foreach (['join', 'seen', 'leave', 'decline'] as $what) {
            $this->ask($this->stranger, $call, $what)->assertForbidden();
        }
    }

    public function test_every_persons_minutes_are_paid_from_the_wallet(): void
    {
        $this->start($this->login, ['group_id' => $this->group()->id]);
        $call = GroupCall::firstOrFail();
        $this->ask($this->login, $call, 'join');
        $this->talk($call, [$this->login], 120);
        $this->ask($this->asha, $call, 'join');
        $this->talk($call, [$this->login, $this->asha], 130); // 5 + 3 started minutes
        $this->ask($this->asha, $call, 'leave')->assertOk();

        $call->refresh();
        $this->assertSame(['ended', 8, '16.00'], [$call->status, $call->charged_minutes, $call->charged_amount]);
        $this->assertSame(84.0, $this->balance());
        $this->assertSame(8, GroupCallUsage::thisMonth());
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/twirp/livekit.RoomService/DeleteRoom') && $r['room'] === $call->room);
        // Nothing more is taken afterwards
        $this->ask($this->login, $call, 'leave');
        $this->assertSame(84.0, $this->balance());
    }

    public function test_the_call_goes_on_while_two_are_in_it(): void
    {
        $call = $this->callOfThree();
        $this->ask($this->john, $call, 'leave');
        $this->assertTrue($call->refresh()->isOpen());
        $this->ask($this->john, $call, 'join')->assertOk(); // comes back
        $this->ask($this->login, $call, 'leave');
        $this->assertTrue($call->refresh()->isOpen());
        $this->ask($this->john, $call, 'leave');
        $this->assertFalse($call->refresh()->isOpen());
        $this->ask($this->asha, $call, 'join')->assertStatus(409);
    }

    public function test_it_stops_when_the_wallet_is_empty_and_never_takes_more(): void
    {
        $this->tenant->update(['wallet_balance' => 5]); // 2 person-minutes
        $call = $this->callOfThree();
        $this->talk($call, [$this->login, $this->asha, $this->john], 160);

        $call->refresh();
        $this->assertSame(['ended', 'wallet', 2], [$call->status, $call->end_reason, $call->charged_minutes]);
        $this->assertSame(1.0, $this->balance());
        $this->ask($this->asha, $call, 'seen')->assertJsonPath('open', false)->assertJsonPath('reason', 'wallet');
    }

    public function test_closed_browsers_do_not_keep_costing_money(): void
    {
        $call = $this->callOfThree();
        $this->talk($call, [$this->login, $this->asha, $this->john], 60);
        Carbon::setTestNow(now()->addHours(3)); // everybody closed the browser
        $this->artisan('video:clean')->assertSuccessful();
        tenancy()->initialize(Tenant::findOrFail(self::ADMIN));

        $call->refresh();
        $this->assertSame(['ended', 3], [$call->status, $call->charged_minutes]);
        $this->assertSame(94.0, $this->balance());
    }

    public function test_a_call_nobody_joins_is_closed_and_free(): void
    {
        $this->start($this->login, ['group_id' => $this->group()->id]);
        $call = GroupCall::firstOrFail();
        $this->ask($this->login, $call, 'join');
        $this->talk($call, [$this->login], 360);
        $this->assertFalse($call->refresh()->isOpen());
        $this->assertSame(100.0, $this->balance());
    }

    public function test_a_person_is_in_one_call_at_a_time(): void
    {
        $first = $this->callOfThree();
        $this->start($this->admin, ['user_ids' => [$this->asha->id, $this->john->id]])->assertOk();
        $second = GroupCall::latest('id')->firstOrFail();
        $this->ask($this->asha, $second, 'join')->assertOk();

        $this->assertSame(2, $first->people()->present()->count());
        $this->assertSame(1, $second->people()->present()->count());
    }

    public function test_reasons_why_a_call_cannot_start(): void
    {
        $start = fn () => $this->start($this->admin, ['user_ids' => [$this->asha->id]]);
        $this->tenant->update(['wallet_balance' => 1]);
        $start()->assertStatus(402)->assertJsonPath('message', 'The wallet balance is too low for a video call. Please add money.');
        $this->tenant->update(['wallet_balance' => 100]);

        $this->liveKit(limit: 10);
        GroupCallUsage::add(self::ADMIN, 10);
        $start()->assertStatus(402)->assertJsonPath('message', 'The group video minutes of this month are used up. Please contact Softnite.');
        $this->liveKit(limit: 0); // no limit
        $start()->assertOk();

        PlatformSetting::put('livekit_api_secret', null, secret: true);
        $start()->assertStatus(402)->assertJsonPath('message', 'Group video is not set up yet. Please contact Softnite.');
        $this->tenant->update(['video_enabled' => false]);
        $start()->assertStatus(402)->assertJsonPath('message', 'Video calls are not switched on for your account.');
    }

    public function test_too_many_people(): void
    {
        config(['crm.video.group_max' => 2]);
        $this->start($this->admin, ['user_ids' => [$this->asha->id, $this->john->id]])->assertUnprocessable();
        $this->start($this->admin, ['user_ids' => [$this->asha->id]])->assertOk();
    }

    public function test_master_saves_the_keys_and_tests_them(): void
    {
        $save = fn (array $more) => $this->signInMaster()->put('/master/paid-services/group-video', $more + [
            'url' => 'wss://new.livekit.test',
            'api_key' => 'APInew',
            'api_secret' => '',
            'monthly_minutes' => 5000,
            'price_group_video' => 1.5,
        ]);
        $save(['url' => 'http://evil.test'])->assertSessionHasErrors('url');
        $save([])->assertSessionHasNoErrors(); // the saved secret stays
        $this->assertSame(self::SECRET, PlatformSetting::get('livekit_api_secret'));
        $this->assertNotSame(self::SECRET, PlatformSetting::whereKey('livekit_api_secret')->value('value'), 'stored encrypted');
        $this->signInMaster()->get('/master/paid-services')->assertOk()->assertDontSee(self::SECRET);

        Http::fake(['new.livekit.test/*' => Http::sequence()->push(['rooms' => []])->push([], 401)]);
        $this->signInMaster()->post('/master/paid-services/test-livekit')->assertSessionHas('success', 'Connected to LiveKit.');
        $this->signInMaster()->post('/master/paid-services/test-livekit')->assertSessionHas('error', 'LiveKit did not accept the keys.');
        $this->signIn($this->admin)->get('/master/paid-services')->assertRedirect();
    }

    public function test_the_general_price_is_used_when_the_admin_has_no_own_price(): void
    {
        $this->tenant->update(['price_group_video' => null]);
        PlatformSetting::put('price_group_video', 4);
        $call = $this->callOfThree();
        $this->talk($call, [$this->login, $this->asha, $this->john], 40);
        $this->ask($this->login, $call, 'leave');
        $this->ask($this->asha, $call, 'leave');
        $this->assertSame(88.0, $this->balance(), '3 people × 1 minute × ₹4');

        $this->signInMaster()->put('/master/admins/'.self::ADMIN.'/service-prices', ['price_group_video' => 0.5])->assertSessionHasNoErrors();
        $this->assertSame('0.50', (string) Tenant::findOrFail(self::ADMIN)->price_group_video);
    }
}
