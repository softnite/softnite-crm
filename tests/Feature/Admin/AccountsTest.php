<?php

namespace Tests\Feature\Admin;

use App\Models\AgentHoliday;
use App\Models\CallLeg;
use App\Models\CallLog;
use App\Models\Document;
use App\Models\Partner;
use App\Models\Payslip;
use App\Models\Remittance;
use App\Models\SalaryProfile;
use App\Models\TdsCertificate;
use App\Models\User;
use App\Services\Agents\WorkCalendar;
use App\Services\Reports\AttendanceReport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\AdminTestCase;

/** Accounts (requirements.pdf p. 2-3 and 7): holidays, salary, bank remittance, TDS, documents by month. */
class AccountsTest extends AdminTestCase
{
    private User $agent;

    private Partner $partner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->agent = User::create([
            'name' => 'Asha',
            'role' => User::AGENT,
            'agent_code' => 'QA-A1',
            'password' => 'agent-pass',
            'agent_kind' => 'human',
            'languages' => ['hi'],
            'phone_1' => '9100000001',
            'is_active' => true,
            'locale' => 'en',
        ]);
        $this->partner = Partner::create(['code' => 'P001', 'name' => 'Acme']);
    }

    private function portalUser(?Partner $partner = null): User
    {
        $partner ??= $this->partner;

        return User::create([
            'name' => "Login {$partner->code}",
            'role' => User::PARTNER,
            'email' => strtolower($partner->code).'@acme.test',
            'password' => 'portal-pass',
            'partner_id' => $partner->id,
            'is_active' => true,
            'locale' => 'en',
        ]);
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->create('paper.pdf', 50, 'application/pdf');
    }

    public function test_weekly_off_and_holidays_are_given_to_chosen_agents(): void
    {
        $this->signIn()
            ->put('/admin/holidays/weekly-off', ['agent_ids' => [$this->agent->id], 'days' => [3, 7]])
            ->assertSessionHasNoErrors();
        $this->signIn()
            ->post('/admin/holidays', ['agent_ids' => [$this->agent->id], 'date' => '2026-11-10', 'name' => 'Festival'])
            ->assertSessionHasNoErrors();
        $calendar = app(WorkCalendar::class);
        $agent = $this->agent->fresh();

        $this->assertTrue($calendar->isOff($agent, Carbon::parse('2026-11-04')), 'Wednesday');
        $this->assertTrue($calendar->isOff($agent, Carbon::parse('2026-11-10')), 'own holiday');
        $this->assertFalse($calendar->isOff($agent, Carbon::parse('2026-11-05')));
        $this->signIn()->get('/admin/holidays/export')->assertOk()->assertDownload();

        $this->signIn()->delete('/admin/holidays/'.AgentHoliday::firstOrFail()->id);
        $this->assertFalse($calendar->isOff($agent, Carbon::parse('2026-11-10')));
    }

    public function test_answering_a_call_counts_as_present(): void
    {
        $call = CallLog::create([
            'call_id' => 'c1',
            'direction' => 'in',
            'last_event' => 'post',
            'started_at' => '2026-11-05 11:00:00',
        ]);
        CallLeg::create([
            'call_log_id' => $call->id,
            'agent_id' => $this->agent->id,
            'started_at' => '2026-11-05 11:00:00',
            'answered_at' => '2026-11-05 11:00:10',
        ]);
        Carbon::setTestNow('2026-11-30 20:00:00');
        $row = app(AttendanceReport::class)->forMonth(Carbon::parse('2026-11-01'))['rows'][0];
        Carbon::setTestNow();

        $this->assertSame('P', $row['marks'][5]);
        $this->assertSame('W', $row['marks'][1], 'Sunday');
        $this->assertSame('A', $row['marks'][6]);
        $this->assertSame([1, 5, 24, 6], [$row['present'], $row['off'], $row['absent'], $row['working_days']]);
    }

    public function test_typed_deductions_decide_the_net_salary_and_stay(): void
    {
        SalaryProfile::create(['user_id' => $this->agent->id, 'monthly_salary' => 30000]);
        $this->signIn()->post('/admin/payroll/generate', ['month' => '2026-11']);
        $slip = Payslip::firstOrFail();
        $slip->update(['gross' => 20000]);

        $this->signIn()
            ->put("/admin/payroll/payslips/{$slip->id}", [
                'pf' => 1800,
                'esi' => 150,
                'pt' => 200,
                'tds' => 500,
                'advance' => 1000,
            ])
            ->assertSessionHasNoErrors();
        $this->assertEquals(16350, $slip->fresh()->net);

        $this->signIn()->post('/admin/payroll/generate', ['month' => '2026-11']);
        $this->assertEquals(16350, $slip->fresh()->net, 'made again: typed amounts stay');
        $this->signIn()->get('/admin/payroll/export?month=2026-11')->assertOk()->assertDownload();

        $slip->fresh()->update(['status' => 'paid']);
        $this->signIn()
            ->put("/admin/payroll/payslips/{$slip->id}", ['pf' => 0, 'esi' => 0, 'pt' => 0, 'tds' => 0, 'advance' => 0])
            ->assertStatus(422);
    }

    public function test_a_remittance_is_entered_by_the_partner_and_answered_by_the_admin(): void
    {
        $login = $this->portalUser();
        $this->signIn($login)
            ->post('/partner/remittances', [
                'amount' => 50000,
                'transaction_id' => 'UTR77',
                'mode' => 'neft',
                'paid_on' => today()->toDateString(),
                'slip' => $this->pdf(),
            ])
            ->assertSessionHasNoErrors();
        $remittance = Remittance::firstOrFail();
        $this->assertSame(['open', $this->partner->id], [$remittance->status, $remittance->partner_id]);

        $this->signIn()
            ->put("/admin/remittances/{$remittance->id}", ['status' => 'received'])
            ->assertSessionHasErrors('admin_remark');
        $this->signIn()
            ->put("/admin/remittances/{$remittance->id}", ['status' => 'received', 'admin_remark' => 'In bank'])
            ->assertSessionHasNoErrors();
        $this->signIn($login)
            ->get('/partner/remittances')
            ->assertInertia(fn ($page) => $page->where('remittances.data.0.status', 'received'));
        $this->signIn()
            ->get('/admin/remittances?search=UTR77&status=received')
            ->assertInertia(fn ($page) => $page->has('remittances.data', 1));
        $this->signIn()
            ->get("/admin/remittances/{$remittance->id}/slip")
            ->assertOk();
        $this->signIn()->get('/admin/remittances/export')->assertOk()->assertDownload();
    }

    public function test_a_partner_never_sees_another_partners_papers(): void
    {
        $other = $this->portalUser(Partner::create(['code' => 'P002', 'name' => 'Beta']));
        $mine = Remittance::create([
            'partner_id' => $this->partner->id,
            'amount' => 10,
            'transaction_id' => 'X',
            'mode' => 'upi',
            'paid_on' => today(),
            'slip_path' => 'remittances/qa/x.pdf',
        ]);
        $certificate = TdsCertificate::create([
            'partner_id' => $this->partner->id,
            'month' => 4,
            'year' => 2026,
            'path' => 'tds/qa/x.pdf',
        ]);

        $this->signIn($other)
            ->get("/partner/remittances/{$mine->id}/slip")
            ->assertNotFound();
        $this->signIn($other)
            ->get("/partner/tds/{$certificate->id}/file")
            ->assertNotFound();
        $this->signIn($other)->get('/partner/remittances')->assertInertia(fn ($page) => $page->has('remittances.data', 0));
    }

    public function test_a_tds_certificate_is_accepted_or_rejected(): void
    {
        $login = $this->portalUser();
        $this->signIn($login)
            ->post('/partner/tds', ['month' => 4, 'year' => 2026, 'file' => $this->pdf()])
            ->assertSessionHasNoErrors();
        $certificate = TdsCertificate::firstOrFail();

        $this->signIn()
            ->put("/admin/tds/{$certificate->id}", ['status' => 'rejected', 'admin_remark' => 'Wrong quarter'])
            ->assertSessionHasNoErrors();
        $this->signIn($login)
            ->get('/partner/tds')
            ->assertInertia(fn ($page) => $page->where('certificates.data.0.admin_remark', 'Wrong quarter'));
        $this->signIn()->get('/admin/tds?month=4&year=2026')->assertInertia(fn ($page) => $page->has('certificates.data', 1));
        $this->signIn()
            ->get("/admin/tds/{$certificate->id}/file")
            ->assertOk();
        $this->signIn()->get('/admin/tds/export')->assertOk()->assertDownload();
    }

    public function test_documents_by_month_for_agents_and_partners(): void
    {
        $this->signIn()
            ->post('/admin/papers', [
                'who' => 'user',
                'owner_id' => $this->agent->id,
                'type' => 'payment_slip',
                'month' => 10,
                'year' => 2026,
                'file' => $this->pdf(),
            ])
            ->assertSessionHasNoErrors();
        $this->signIn()
            ->post('/admin/papers', [
                'who' => 'partner',
                'owner_id' => $this->partner->id,
                'type' => 'credit_note',
                'month' => 10,
                'year' => 2026,
                'file' => $this->pdf(),
            ])
            ->assertSessionHasNoErrors();

        $this->signIn()
            ->get('/admin/papers?who=user&month=10&year=2026&search=Asha')
            ->assertInertia(fn ($page) => $page->has('papers.data', 1)->where('papers.data.0.owner_code', 'QA-A1'));
        $this->signIn()->get('/admin/papers?who=partner&month=9')->assertInertia(fn ($page) => $page->has('papers.data', 0));
        $this->signIn()->get('/admin/papers/export?who=partner')->assertOk()->assertDownload();

        $credit = Document::where('type', 'credit_note')->firstOrFail();
        $this->signIn($this->agent)
            ->get("/documents/{$credit->id}")
            ->assertForbidden();
        $this->signIn($this->portalUser())
            ->get("/documents/{$credit->id}")
            ->assertOk();
    }
}
