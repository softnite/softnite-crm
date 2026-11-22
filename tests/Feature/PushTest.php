<?php

namespace Tests\Feature;

use App\Models\Central\PlatformSetting;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\Alerts\Alerts;
use App\Services\Alerts\PushSender;
use Tests\AdminTestCase;

/** Notifications on the phone when the app is closed. The push service of the browser is a pretend one. */
class PushTest extends AdminTestCase
{
    private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/abc';

    private User $asha;

    /** @var list<array> messages the pretend push service got */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->asha = $this->agent('asha@qa.test');
        $this->pretendPushService(201);
    }

    private function agent(string $email): User
    {
        return User::create([
            'name' => ucfirst(strtok($email, '@')),
            'role' => User::AGENT,
            'email' => $email,
            'password' => 'agent-pass',
            'agent_kind' => 'human',
            'is_active' => true,
            'locale' => 'en',
        ]);
    }

    private function pretendPushService(int $status): void
    {
        $this->mock(PushSender::class)
            ->shouldReceive('send')
            ->andReturnUsing(function (PushSubscription $phone, array $message) use ($status) {
                $this->sent[] = [$phone->user_id, $message];

                return $status;
            });
    }

    private function subscribe(User $user, string $endpoint = self::ENDPOINT)
    {
        return $this->signIn($user)->postJson('/push', ['endpoint' => $endpoint, 'keys' => ['p256dh' => 'key', 'auth' => 'auth']]);
    }

    private function alert(User $user): void
    {
        app(Alerts::class)->send([$user], 'leads', ':count new leads were given to you.', ['count' => 3], '/agent');
        $this->signIn($user)->get('/agent/leave'); // waiting messages go out after a page
    }

    public function test_an_alert_reaches_the_phone(): void
    {
        $this->subscribe($this->asha)->assertOk();
        $this->alert($this->asha);

        $this->assertSame(
            [[$this->asha->id, ['title' => 'QA Calls', 'body' => '3 new leads were given to you.', 'url' => '/agent']]],
            $this->sent,
        );
    }

    public function test_nothing_is_sent_without_a_phone_or_after_switching_off(): void
    {
        $this->alert($this->asha);
        $this->subscribe($this->asha);
        $this->signIn($this->asha)->deleteJson('/push', ['endpoint' => self::ENDPOINT])->assertOk();
        $this->alert($this->asha);

        $this->assertSame([], $this->sent);
    }

    public function test_a_phone_belongs_to_the_person_logged_in_on_it(): void
    {
        $john = $this->agent('john@qa.test');
        $this->subscribe($this->asha);
        $this->subscribe($john);
        $this->assertSame([$john->id], PushSubscription::pluck('user_id')->all());

        // Nobody can switch off another person's phone
        $this->signIn($this->asha)->deleteJson('/push', ['endpoint' => self::ENDPOINT]);
        $this->assertSame(1, PushSubscription::count());
    }

    public function test_a_phone_that_is_gone_is_forgotten(): void
    {
        $this->pretendPushService(410);
        $this->subscribe($this->asha);
        $this->alert($this->asha);
        $this->assertSame(0, PushSubscription::count());
    }

    public function test_the_server_posts_only_to_known_push_services(): void
    {
        foreach (['https://evil.test/x', 'http://fcm.googleapis.com/x', 'https://fcm.googleapis.com.evil.test/x', 'https://127.0.0.1/x'] as $bad) {
            $this->subscribe($this->asha, $bad)->assertUnprocessable();
        }
        foreach (['https://web.push.apple.com/x', 'https://updates.push.services.mozilla.com/x', 'https://sg2p.notify.windows.com/x'] as $good) {
            $this->subscribe($this->asha, $good)->assertOk();
        }
    }

    public function test_a_chat_message_reaches_the_phone(): void
    {
        $this->subscribe($this->asha);
        $this->signIn($this->admin)->postJson("/admin/chat/{$this->asha->id}", ['body' => 'Call me'])->assertOk();

        $this->assertSame(['title' => 'QA Admin', 'body' => 'Call me', 'url' => "/agent/chat?with={$this->admin->id}"], $this->sent[0][1]);
    }

    public function test_a_video_call_reaches_the_phone(): void
    {
        tenant()->update(['video_enabled' => true, 'wallet_balance' => 500]);
        $this->subscribe($this->asha);
        $this->signIn($this->admin)->postJson("/video/start/{$this->asha->id}", ['offer' => 'sdp'])->assertOk();

        $this->assertSame('QA Admin is calling you on video.', $this->sent[0][1]['body']);
    }

    public function test_the_servers_key_is_made_once_and_kept_secret(): void
    {
        if (! @openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC])) {
            $this->markTestSkipped('This PHP finds no openssl.cnf (Windows): set OPENSSL_CONF. A Linux server has it.');
        }
        $this->app->forgetInstance(PushSender::class);
        $sender = new PushSender;
        $key = $sender->publicKey();

        $this->assertSame($key, (new PushSender)->publicKey());
        $this->assertGreaterThan(80, strlen($key));
        $this->assertNotSame(
            PlatformSetting::get('push_private_key'),
            PlatformSetting::whereKey('push_private_key')->value('value'),
            'stored encrypted',
        );
    }
}
