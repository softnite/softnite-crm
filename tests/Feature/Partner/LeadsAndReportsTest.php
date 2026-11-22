<?php

namespace Tests\Feature\Partner;

use App\Models\AgentStatusLog;
use App\Models\CallLog;
use App\Models\Campaign;
use App\Models\Group;
use App\Models\Lead;
use App\Models\Partner;
use App\Models\QualityScore;
use App\Models\User;
use App\Services\Reports\QualityReport;
use Illuminate\Http\UploadedFile;
use Tests\AdminTestCase;

/** Partner portal → campaigns, leads and reports (requirements.pdf p. 5-6). */
class LeadsAndReportsTest extends AdminTestCase
{
    private Partner $partner;

    private User $login;

    private User $asha;

    private Campaign $campaign;

    protected function setUp(): void
    {
        parent::setUp();
        $this->partner = Partner::create(['code' => 'P001', 'name' => 'Acme']);
        $this->login = $this->person('login@acme.test', User::PARTNER, $this->partner);
        $this->asha = $this->person('asha@qa.test', User::AGENT, $this->partner);
        $this->campaign = Campaign::create(['name' => 'Loans', 'status' => 'active', 'partner_id' => $this->partner->id]);
    }

    private function person(string $email, string $role, ?Partner $partner): User
    {
        return User::create([
            'name' => ucfirst(strtok($email, '@')),
            'role' => $role,
            'email' => $email,
            'agent_code' => $role === User::AGENT ? strtoupper('QA-'.strtok($email, '@')) : null,
            'password' => 'portal-pass',
            'partner_id' => $partner?->id,
            'is_active' => true,
            'takes_outgoing' => true,
            'locale' => 'en',
        ]);
    }

    private function lead(array $data = []): Lead
    {
        return Lead::create(
            $data + [
                'campaign_id' => $this->campaign->id,
                'name' => 'Ravi',
                'phone' => '98765'.str_pad((string) (Lead::count() + 10000), 5, '0', STR_PAD_LEFT),
                'status' => 'new',
                'assigned_to' => $this->asha->id,
            ],
        );
    }

    public function test_a_partner_makes_its_own_campaign_with_script(): void
    {
        $group = Group::create(['name' => 'Pre-sales']);
        $this->signIn($this->login)
            ->post('/partner/campaigns', ['name' => 'Cards', 'status' => 'active'])
            ->assertSessionHasErrors('group_id');
        $this->signIn($this->login)
            ->post('/partner/campaigns', ['name' => 'Cards', 'status' => 'active', 'group_id' => $group->id])
            ->assertSessionHasNoErrors();
        $cards = Campaign::where('name', 'Cards')->firstOrFail();
        $this->assertSame($this->partner->id, $cards->partner_id);

        $this->signIn($this->login)
            ->put("/partner/campaigns/{$cards->id}/scripts/hi", [
                'script' => 'Namaste',
                'qa' => [['q' => 'Price?', 'a' => '999']],
            ])
            ->assertSessionHasNoErrors();
        $this->signIn($this->login)
            ->get("/partner/campaigns/{$cards->id}")
            ->assertOk();
        $this->assertSame('Namaste', $cards->scripts()->firstOrFail()->script);
    }

    public function test_another_partners_campaign_cannot_be_opened_or_changed(): void
    {
        $other = Campaign::create([
            'name' => 'Secret',
            'status' => 'active',
            'partner_id' => Partner::create(['code' => 'P2', 'name' => 'Beta'])->id,
        ]);

        $this->signIn($this->login)
            ->get("/partner/campaigns/{$other->id}")
            ->assertNotFound();
        $this->signIn($this->login)
            ->put("/partner/campaigns/{$other->id}/scripts/hi", ['script' => 'x'])
            ->assertNotFound();
        $this->signIn($this->login)
            ->post('/partner/leads/upload', [
                'campaign_id' => $other->id,
                'file' => UploadedFile::fake()->createWithContent('l.csv', "name,mobile\nA,9876543210"),
            ])
            ->assertSessionHasErrors('campaign_id');
    }

    public function test_upload_gives_leads_to_the_agent_id_in_the_file_or_shares_them(): void
    {
        $john = $this->person('john@qa.test', User::AGENT, $this->partner);
        $stranger = $this->person('stranger@qa.test', User::AGENT, null);
        $file = UploadedFile::fake()->createWithContent(
            'leads.csv',
            implode("\n", [
                'name,mobile,email,state,agent_id',
                "A,9876500001,,Kerala,{$john->agent_code}",
                "B,9876500002,,Kerala,{$stranger->agent_code}",
                'C,12,,,',
            ]),
        );
        $this->signIn($this->login)
            ->post('/partner/leads/upload', ['campaign_id' => $this->campaign->id, 'file' => $file])
            ->assertSessionHasNoErrors();

        $this->assertSame($john->id, Lead::where('phone', '9876500001')->value('assigned_to'));
        $this->assertContains(
            Lead::where('phone', '9876500002')->value('assigned_to'),
            [$this->asha->id, $john->id],
            'only own agents',
        );
        $this->assertTrue(Lead::where('name', 'C')->firstOrFail()->is_invalid);
        $this->signIn($this->login)
            ->get('/partner/leads?flag=invalid')
            ->assertInertia(fn ($page) => $page->has('leads.data', 1))
            ->assertDontSee('9876500001');
    }

    public function test_leads_are_transferred_only_between_own_agents(): void
    {
        $john = $this->person('john@qa.test', User::AGENT, $this->partner);
        $stranger = $this->person('stranger@qa.test', User::AGENT, null);
        $mine = $this->lead();
        $foreign = $this->lead(['campaign_id' => Campaign::create(['name' => 'X', 'status' => 'active'])->id]);
        $send = fn (User $to) => $this->signIn($this->login)->post('/partner/leads/transfer', [
            'lead_ids' => [$mine->id, $foreign->id],
            'agent_id' => $to->id,
        ]);

        $send($stranger)->assertSessionHasErrors('agent_id');
        $send($john)->assertSessionHasNoErrors();
        $this->assertSame([$john->id, $this->asha->id], [$mine->fresh()->assigned_to, $foreign->fresh()->assigned_to]);
    }

    public function test_the_outgoing_summary_has_counts_and_percentages(): void
    {
        foreach (['qualified', 'qualified', 'not_interested', 'not_answered'] as $status) {
            $this->lead(['status' => $status]);
        }
        $this->lead(['source' => 'incoming', 'status' => 'qualified']);

        $this->signIn($this->login)
            ->get('/partner/reports/leads/out')
            ->assertInertia(
                fn ($page) => $page
                    ->where('summary.0.total', 4)
                    ->where('summary.0.statuses.qualified.count', 2)
                    ->where('summary.0.statuses.qualified.percent', 50)
                    ->where('leads', null),
            );
        $this->signIn($this->login)
            ->get('/partner/reports/leads/out?status=qualified')
            ->assertInertia(fn ($page) => $page->has('leads.data', 2));
        $this->signIn($this->login)
            ->get('/partner/reports/leads/in')
            ->assertInertia(fn ($page) => $page->where('summary.0.total', 1));
        $this->signIn($this->login)->get('/partner/reports/leads/out/export')->assertOk()->assertDownload();
    }

    private function callRow(string $direction, array $more = []): CallLog
    {
        return CallLog::create(
            $more + [
                'call_id' => uniqid(),
                'direction' => $direction,
                'last_event' => 'post',
                'agent_id' => $this->asha->id,
                'lead_id' => $this->lead()->id,
                'is_missed' => false,
                'started_at' => now(),
            ],
        );
    }

    public function test_a_partner_scores_an_outgoing_call_on_five_points(): void
    {
        $call = $this->callRow('out');
        $marks = ['pronunciation' => 18, 'script' => 15, 'qa' => 12, 'heard' => 20, 'closing' => 10];

        $this->signIn($this->login)
            ->post("/partner/calls/{$call->id}/score", ['marks' => ['script' => 0] + $marks])
            ->assertSessionHasErrors('marks.script');
        $this->signIn($this->login)
            ->post("/partner/calls/{$call->id}/score", ['marks' => $marks])
            ->assertSessionHasNoErrors();
        $this->assertSame(75, (int) QualityScore::firstOrFail()->total);
    }

    public function test_call_missing_of_incoming_calls_is_counted_by_the_software(): void
    {
        $call = $this->callRow('in');
        foreach (range(1, 7) as $i) {
            $this->callRow('in');
        }
        foreach (range(1, 2) as $i) {
            $this->callRow('in', ['is_missed' => true]);
        }
        $this->signIn($this->login)
            ->post("/partner/calls/{$call->id}/score", [
                'marks' => ['pronunciation' => 15, 'qa' => 15, 'heard' => 15, 'closing' => 15, 'script' => 20],
            ])
            ->assertSessionHasNoErrors();

        $score = QualityScore::firstOrFail();
        $this->assertArrayNotHasKey('script', $score->marks, 'cannot be typed');
        $this->assertSame(76, (int) $score->total, '4 × 15 + 16 for 2 missed of 10');
        $row = app(QualityReport::class)->forRange(now()->subDay(), now(), $this->partner->id)[0];
        $this->assertSame([10, 2, 20.0, 16.0], array_values($row['missing']));
        $this->assertNull($row['ai']);
    }

    public function test_a_call_of_another_partner_cannot_be_scored_or_heard(): void
    {
        $call = $this->callRow('out', ['recording_url' => 'https://example.com/a.wav']);
        $other = $this->person('other@beta.test', User::PARTNER, Partner::create(['code' => 'P2', 'name' => 'Beta']));

        $this->signIn($other)
            ->post("/partner/calls/{$call->id}/score", ['marks' => ['script' => 10]])
            ->assertNotFound();
        $this->signIn($other)
            ->get("/partner/calls/{$call->id}/recording")
            ->assertForbidden();
    }

    public function test_reports_show_only_the_partners_agents(): void
    {
        $this->person('stranger@qa.test', User::AGENT, null);

        $this->signIn($this->login)->get('/partner/reports/attendance')->assertInertia(fn ($page) => $page->has('report.rows', 1));
        $this->signIn($this->login)
            ->get('/partner/reports/productivity')
            ->assertInertia(fn ($page) => $page->has('report.rows', 1));
        foreach (['partner' => $this->login, 'admin' => $this->admin] as $area => $user) {
            foreach (['quality', 'productivity', 'attendance'] as $report) {
                $this->signIn($user)
                    ->get("/$area/reports/$report/export")
                    ->assertOk()
                    ->assertDownload();
            }
        }
    }

    public function test_productivity_over_several_days_leaves_out_the_weekly_off(): void
    {
        $monday = now()->startOfWeek()->subWeek();
        $this->asha->update(['weekly_off' => [2]]); // Tuesday
        foreach ([0, 2] as $day) {
            $start = $monday->copy()->addDays($day)->setTime(10, 0);
            AgentStatusLog::create([
                'user_id' => $this->asha->id,
                'status' => 'available',
                'started_at' => $start->copy()->subHour(), // before office hours: not counted
                'ended_at' => $start->copy()->addHours(6),
            ]);
            $this->callRow('out', ['started_at' => $start->copy()->addHour(), 'talk_seconds' => 4 * 3600]);
        }
        $url = '/partner/reports/productivity?from='.$monday->toDateString().'&to='.$monday->copy()->addDays(2)->toDateString();

        $this->signIn($this->login)->get($url)->assertInertia(
            fn ($page) => $page
                ->where('report.rows.0.work_seconds', 2 * 8 * 3600)
                ->where('report.rows.0.available_seconds', 12 * 3600)
                ->where('report.rows.0.talk_seconds', 8 * 3600)
                ->where('report.rows.0.idle_seconds', 4 * 3600)
                ->where('report.rows.0.idle_pct', 25)
                ->where('report.rows.0.used_pct', 50),
        );
    }

    public function test_wrong_dates_give_a_message_not_an_error_page(): void
    {
        foreach (['quality?from=bad', 'productivity?to=bad', 'attendance?month=bad'] as $report) {
            $this->signIn($this->login)->get("/partner/reports/$report")->assertSessionHasErrors();
        }
        // The other way round
        $this->signIn($this->login)->get('/partner/reports/productivity?from=2026-11-10&to=2026-11-01')->assertOk();
    }
}
