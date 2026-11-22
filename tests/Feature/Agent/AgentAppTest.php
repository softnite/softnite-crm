<?php

namespace Tests\Feature\Agent;

use App\Models\Alert;
use App\Models\AppAdvert;
use App\Models\Campaign;
use App\Models\Document;
use App\Models\Lead;
use App\Models\Partner;
use App\Models\Payslip;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\AdminTestCase;

/** The agent app (requirements.pdf p. 8-9): profile, campaigns, outcomes, incoming leads, attendance, banners. */
class AgentAppTest extends AdminTestCase
{
    private User $asha;

    private Campaign $campaign;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->asha = $this->agent('asha@qa.test');
        $this->campaign = Campaign::create(['name' => 'Loans', 'status' => 'active']);
    }

    private function agent(string $email): User
    {
        return User::create([
            'name' => ucfirst(strtok($email, '@')),
            'role' => User::AGENT,
            'email' => $email,
            'agent_code' => 'QA-'.strtoupper(strtok($email, '@')),
            'password' => 'agent-pass',
            'agent_kind' => 'human',
            'is_active' => true,
            'takes_outgoing' => true,
            'status' => 'available',
            'locale' => 'en',
        ]);
    }

    private function lead(array $data = []): Lead
    {
        return Lead::create(
            $data + [
                'campaign_id' => $this->campaign->id,
                'name' => 'Ravi',
                'phone' => '98765'.(Lead::count() + 10000),
                'email' => 'ravi.kumar@example.com',
                'status' => 'new',
                'assigned_to' => $this->asha->id,
            ],
        );
    }

    public function test_qualified_needs_state_and_product_and_saves_the_customer_details(): void
    {
        $lead = $this->lead();
        $send = fn (array $data) => $this->signIn($this->asha)->post("/agent/leads/{$lead->id}/outcome", $data);

        $send(['outcome' => 'qualified'])->assertSessionHasErrors(['name', 'state', 'product']);
        $send(['outcome' => 'qualified', 'name' => 'Ravi', 'state' => 'Nowhere', 'product' => 'Loan'])->assertSessionHasErrors(
            'state',
        );
        $send([
            'outcome' => 'qualified',
            'name' => 'Ravi Kumar',
            'phone_2' => '9123456780',
            'address' => '1 MG Road',
            'state' => 'Kerala',
            'product' => 'Home loan',
        ])->assertSessionHasNoErrors();

        $lead->refresh();
        $this->assertSame(
            ['qualified', 'Ravi Kumar', '9123456780', '1 MG Road', 'Kerala', 'Home loan'],
            [$lead->status, $lead->name, $lead->phone_2, $lead->address, $lead->state, $lead->product],
        );
    }

    public function test_remarks_are_needed_and_other_results_do_not_change_the_customer(): void
    {
        $lead = $this->lead();
        $send = fn (array $data) => $this->signIn($this->asha)->post("/agent/leads/{$lead->id}/outcome", $data);

        foreach (['not_interested', 'feedback', 'reschedule'] as $outcome) {
            $send(['outcome' => $outcome])->assertSessionHasErrors('note');
        }
        $send(['outcome' => 'not_answered', 'name' => 'Hacked'])->assertSessionHasNoErrors();
        $this->assertSame(['Ravi', 'not_answered'], [$lead->fresh()->name, $lead->fresh()->status]);
    }

    public function test_leads_to_try_again_stay_on_the_home_screen(): void
    {
        $this->lead(['status' => 'not_answered']);
        $this->lead(['status' => 'not_connected']);
        $this->lead(['status' => 'qualified']);

        $this->signIn($this->asha)->get('/agent')->assertInertia(fn ($page) => $page->has('again', 2)->has('fresh', 0));
    }

    public function test_home_shows_one_campaign_when_it_is_chosen(): void
    {
        $other = Campaign::create(['name' => 'Cards', 'status' => 'active']);
        $this->lead();
        $this->lead(['campaign_id' => $other->id]);

        $this->signIn($this->asha)->get('/agent')->assertInertia(fn ($page) => $page->has('fresh', 2));
        $this->signIn($this->asha)
            ->get("/agent?campaign={$other->id}")
            ->assertInertia(fn ($page) => $page->has('fresh', 1)->where('campaignId', $other->id));
    }

    public function test_incoming_callers_have_their_own_screen_and_results(): void
    {
        $caller = $this->lead(['source' => 'incoming', 'status' => 'missed_call']);
        $this->lead(['source' => 'incoming', 'status' => 'feedback']);

        $this->signIn($this->asha)->get('/agent')->assertInertia(fn ($page) => $page->has('fresh', 0)->has('again', 0));
        $this->signIn($this->asha)->get('/agent/incoming')->assertInertia(fn ($page) => $page->has('open', 1)->has('done', 1));
        $send = fn (array $data) => $this->signIn($this->asha)->post("/agent/leads/{$caller->id}/outcome", $data);
        $send(['outcome' => 'not_answered'])->assertSessionHasErrors('outcome');
        $send(['outcome' => 'feedback', 'note' => 'Happy'])->assertRedirect('/agent/incoming');
    }

    public function test_campaign_script_can_be_read_and_downloaded_only_by_its_agents(): void
    {
        $this->campaign
            ->scripts()
            ->create(['language' => 'hi', 'script' => 'Namaste', 'qa' => [['q' => 'Price?', 'a' => '999']]]);
        $this->lead();

        $this->signIn($this->asha)
            ->get('/agent/campaigns')
            ->assertInertia(fn ($page) => $page->where('chosen.name', 'Loans')->where('scripts.0.text', 'Namaste'));
        $file = $this->signIn($this->asha)
            ->get("/agent/campaigns/{$this->campaign->id}/script/hi")
            ->assertDownload();
        $this->assertStringContainsString('Namaste', $file->streamedContent());
        $this->assertStringContainsString('A: 999', $file->streamedContent());

        $this->signIn($this->agent('john@qa.test'))
            ->get("/agent/campaigns/{$this->campaign->id}/script/hi")
            ->assertNotFound();
    }

    public function test_profile_photo(): void
    {
        $this->signIn($this->asha)
            ->post('/agent/profile/photo', ['photo' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')])
            ->assertSessionHasErrors('photo');
        $this->signIn($this->asha)
            ->post('/agent/profile/photo', ['photo' => UploadedFile::fake()->image('me.jpg')])
            ->assertSessionHasNoErrors();

        $this->signIn($this->asha->fresh())
            ->get('/agent/profile')
            ->assertInertia(
                fn ($page) => $page
                    ->where('profile.name', 'Asha')
                    ->where('auth.user.photo', fn ($url) => str_starts_with($url, '/photos/')),
            );
        $this->signIn($this->asha)
            ->get("/photos/{$this->asha->id}")
            ->assertOk();
    }

    public function test_attendance_shows_only_my_month_and_salary(): void
    {
        $this->agent('john@qa.test');
        Payslip::create([
            'user_id' => $this->asha->id,
            'month' => now()->format('Y-m'),
            'days_in_month' => 30,
            'absent_days' => 0,
            'payable_days' => 30,
            'monthly_salary' => 20000,
            'gross' => 20000,
            'pf' => 1800,
            'esi' => 150,
            'pt' => 200,
            'tds' => 0,
            'advance' => 0,
            'net' => 17850,
            'status' => 'draft',
        ]);

        $this->signIn($this->asha)
            ->get('/agent/attendance')
            ->assertInertia(fn ($page) => $page->where('row.agent', 'Asha')->where('slip.deductions', 2150));
        $this->signIn($this->asha)->get('/agent/attendance?month=bad')->assertSessionHasErrors('month');
    }

    public function test_admin_banner_is_shown_until_it_is_hidden(): void
    {
        $this->signIn($this->admin)
            ->post('/admin/adverts', ['title' => 'Diwali', 'file' => UploadedFile::fake()->image('b.jpg')])
            ->assertSessionHasNoErrors();
        $this->signIn($this->admin)
            ->post('/admin/adverts', ['title' => 'Bad', 'file' => UploadedFile::fake()->create('b.exe', 5)])
            ->assertSessionHasErrors('file');
        $advert = AppAdvert::firstOrFail();

        $this->signIn($this->asha)->get('/agent')->assertInertia(fn ($page) => $page->has('adverts', 1));
        $this->signIn($this->asha)
            ->get("/adverts/{$advert->id}")
            ->assertOk();
        $this->signIn($this->admin)->put("/admin/adverts/{$advert->id}", ['title' => 'Diwali', 'is_active' => false]);
        $this->signIn($this->asha)->get('/agent')->assertInertia(fn ($page) => $page->has('adverts', 0));
        $this->signIn($this->admin)->delete("/admin/adverts/{$advert->id}");
        Storage::disk('local')->assertMissing($advert->path);
    }

    public function test_agents_are_told_about_new_leads_and_salary_slips(): void
    {
        $partner = Partner::create(['code' => 'P1', 'name' => 'Acme']);
        $this->asha->update(['partner_id' => $partner->id]);
        $this->campaign->update(['partner_id' => $partner->id]);
        $login = User::create([
            'name' => 'Login',
            'role' => User::PARTNER,
            'email' => 'l@acme.test',
            'password' => 'portal-pass',
            'partner_id' => $partner->id,
            'is_active' => true,
            'locale' => 'en',
        ]);
        $this->signIn($login)
            ->post('/partner/leads/upload', [
                'campaign_id' => $this->campaign->id,
                'file' => UploadedFile::fake()->createWithContent('l.csv', "name,mobile\nA,9876500001\nB,9876500002"),
            ])
            ->assertSessionHasNoErrors();
        $this->signIn($this->admin)
            ->post('/admin/papers', [
                'who' => 'user',
                'owner_id' => $this->asha->id,
                'type' => 'payment_slip',
                'month' => 10,
                'year' => 2026,
                'file' => UploadedFile::fake()->create('slip.pdf', 10, 'application/pdf'),
            ])
            ->assertSessionHasNoErrors();

        $alerts = Alert::where('user_id', $this->asha->id)->get();
        $this->assertSame(['leads', 'payslip'], $alerts->pluck('kind')->all());
        $this->assertSame(['count' => 2], $alerts[0]->params);
    }

    public function test_a_sub_admin_without_the_menu_cannot_download_documents(): void
    {
        Storage::disk('local')->put('kyc.pdf', 'secret');
        $paper = Document::create([
            'owner_type' => 'user',
            'owner_id' => $this->asha->id,
            'type' => 'kyc',
            'title' => 'KYC',
            'path' => 'kyc.pdf',
        ]);
        $sub = $this->agent('sub@qa.test');
        $sub->update(['role' => User::SUB_ADMIN, 'menus' => ['leads']]);

        $this->signIn($sub)
            ->get("/documents/{$paper->id}")
            ->assertForbidden();
        $sub->update(['menus' => ['documents']]);
        $this->signIn($sub->fresh())
            ->get("/documents/{$paper->id}")
            ->assertOk();
        $this->signIn($this->agent('john@qa.test'))
            ->get("/documents/{$paper->id}")
            ->assertForbidden();
    }
}
