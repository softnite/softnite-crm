<?php

namespace Tests\Feature\Partner;

use App\Mail\AlertMail;
use App\Models\Alert;
use App\Models\CallLog;
use App\Models\Lead;
use App\Models\Partner;
use App\Models\User;
use App\Services\Alerts\AgentWatch;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\AdminTestCase;

/** alerts:watch — due call-backs, idle agents, missed calls and missed call-backs (requirements.pdf p. 7). */
class AgentWatchTest extends AdminTestCase
{
    private User $login;

    private User $asha;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(now()->setTime(12, 0)); // office time
        $partner = Partner::create(['code' => 'P001', 'name' => 'Acme', 'is_active' => true]);
        $person = [
            'password' => 'portal-pass',
            'partner_id' => $partner->id,
            'agent_kind' => 'human',
            'is_active' => true,
            'locale' => 'en',
        ];
        $this->login = User::create(['name' => 'Login', 'role' => User::PARTNER, 'email' => 'l@acme.test'] + $person);
        $this->asha = User::create(['name' => 'Asha', 'role' => User::AGENT, 'email' => 'asha@qa.test'] + $person);
        $this->asha->update(['status' => 'available', 'status_changed_at' => now()->subMinutes(30)]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function lead(array $data = []): Lead
    {
        return Lead::create(
            $data + ['name' => 'Ravi', 'phone' => '9876500001', 'status' => 'new', 'assigned_to' => $this->asha->id],
        );
    }

    private function watch(): void
    {
        app(AgentWatch::class)->run();
    }

    /** @return list<string> kinds of the person's notifications */
    private function kinds(User $user): array
    {
        return Alert::where('user_id', $user->id)->orderBy('id')->pluck('kind')->all();
    }

    public function test_idle_agent_with_waiting_leads_is_reported_once(): void
    {
        $this->watch();
        $this->assertSame([], $this->kinds($this->login), 'no leads waiting');

        $this->lead();
        $this->watch();
        $this->watch();
        $this->assertSame(['idle'], $this->kinds($this->login));
    }

    public function test_busy_agents_and_breaks_are_not_idle(): void
    {
        $lead = $this->lead();
        $this->asha->update(['status_changed_at' => now()->subMinutes(5)]);
        $this->watch();
        $this->asha->update(['status_changed_at' => now()->subHour(), 'status' => 'break']);
        $this->watch();
        $this->asha->update(['status' => 'available']);
        $lead->activities()->create(['user_id' => $this->asha->id, 'type' => 'outcome', 'outcome' => 'feedback']);
        $this->watch();

        $this->assertSame([], $this->kinds($this->login));
    }

    public function test_nobody_is_idle_outside_office_hours(): void
    {
        $this->lead();
        Carbon::setTestNow(now()->setTime(21, 0));
        $this->watch();
        $this->assertSame([], $this->kinds($this->login));
    }

    public function test_missed_incoming_call_is_reported_once(): void
    {
        CallLog::create([
            'call_id' => 'm1',
            'direction' => 'in',
            'last_event' => 'post',
            'agent_id' => $this->asha->id,
            'is_missed' => true,
            'started_at' => now()->subMinutes(3),
        ]);
        $this->watch();
        $this->watch();
        $this->assertSame(['missed_call'], $this->kinds($this->login));
    }

    public function test_call_back_reminds_the_agent_and_a_late_one_is_told_to_the_partner(): void
    {
        $this->asha->update(['status' => 'break']);
        $lead = $this->lead(['status' => 'reschedule', 'reschedule_at' => now()->addMinutes(5)]);
        $this->watch();
        $this->assertSame([], $this->kinds($this->asha));

        Carbon::setTestNow(now()->addMinutes(6));
        $this->watch();
        $this->assertSame(['callback_due'], $this->kinds($this->asha));
        $this->assertSame([], $this->kinds($this->login));

        Carbon::setTestNow(now()->addMinutes(20));
        $this->watch();
        $this->watch();
        $this->assertSame(['callback_due'], $this->kinds($this->asha));
        $this->assertSame(['missed_callback'], $this->kinds($this->login));

        // Called back → no more news
        $lead->update(['status' => 'qualified', 'reschedule_at' => null]);
        Carbon::setTestNow(now()->addHour());
        $this->watch();
        $this->assertSame(['missed_callback'], $this->kinds($this->login));
    }

    public function test_the_command_runs_for_every_admin(): void
    {
        $this->lead();
        $tenant = tenant();
        $this->artisan('alerts:watch')->assertSuccessful();
        tenancy()->initialize($tenant);
        $this->assertSame(['idle'], $this->kinds($this->login));
    }

    public function test_an_email_is_sent_when_the_mail_server_is_set_up(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp']);
        $this->signIn($this->asha)
            ->post('/agent/leave', [
                'from_date' => now()->addDay()->toDateString(),
                'to_date' => now()->addDay()->toDateString(),
                'kind' => 'paid',
                'reason' => 'Wedding',
            ])
            ->assertSessionHasNoErrors();

        Mail::assertSent(
            AlertMail::class,
            fn (AlertMail $mail) => $mail->hasTo('l@acme.test') && str_contains($mail->text, 'Asha'),
        );
    }
}
