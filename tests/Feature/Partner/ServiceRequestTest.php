<?php

namespace Tests\Feature\Partner;

use App\Models\AgentService;
use App\Models\Partner;
use App\Models\PartnerService;
use App\Models\Ticket;
use App\Models\User;
use App\Models\VirtualNumber;
use Tests\AdminTestCase;

/** Partner portal → Service requests (requirements.pdf p. 3-5). */
class ServiceRequestTest extends AdminTestCase
{
    private Partner $partner;

    private User $login;

    protected function setUp(): void
    {
        parent::setUp();
        $this->partner = Partner::create(['code' => 'P001', 'name' => 'Acme']);
        $this->login = $this->person('login@acme.test', User::PARTNER, $this->partner);
    }

    private function person(string $email, string $role, ?Partner $partner): User
    {
        return User::create([
            'name' => $email,
            'role' => $role,
            'email' => $email,
            'agent_code' => $role === User::AGENT ? 'QA-'.substr($email, 0, 4) : null,
            'password' => 'portal-pass',
            'partner_id' => $partner?->id,
            'is_active' => true,
            'locale' => 'en',
        ]);
    }

    private function send(array $data)
    {
        return $this->signIn($this->login)->post('/partner/tickets', $data + ['remark' => 'Please help']);
    }

    public function test_agent_addition_keeps_the_chosen_services_with_grade_and_price(): void
    {
        $service = AgentService::create(['name' => 'Tele sales', 'grade' => 'A', 'price' => 15000]);
        $sold = PartnerService::create(['agent_service_id' => $service->id, 'price' => 22000]);

        $this->send(['type' => 'agent_addition'])->assertSessionHasErrors('service_ids');
        $this->send(['type' => 'agent_addition', 'service_ids' => [$sold->id]])->assertSessionHasNoErrors();

        $ticket = Ticket::firstOrFail();
        $this->assertMatchesRegularExpression('/^SR-\d{6}$/', $ticket->ticket_no);
        $this->assertEquals(
            ['id' => $sold->id, 'name' => 'Tele sales', 'grade' => 'A', 'price' => 22000],
            $ticket->details['services'][0],
        );
    }

    public function test_a_partner_chooses_only_its_own_agents(): void
    {
        $mine = $this->person('mine@qa.test', User::AGENT, $this->partner);
        $other = $this->person('other@qa.test', User::AGENT, null);

        $this->send(['type' => 'agent_deletion', 'agent_id' => $other->id])->assertSessionHasErrors('agent_id');
        $this->send(['type' => 'agent_deletion', 'agent_id' => $mine->id])->assertSessionHasNoErrors();
    }

    public function test_only_a_free_incoming_number_can_be_asked_for(): void
    {
        $free = VirtualNumber::create(['number' => '9800000001', 'direction' => 'in']);
        $taken = VirtualNumber::create(['number' => '9800000002', 'direction' => 'in', 'partner_id' => $this->partner->id]);

        $this->send(['type' => 'change_incoming', 'number_id' => $taken->id])->assertSessionHasErrors('number_id');
        $this->send(['type' => 'change_incoming', 'number_id' => $free->id])->assertSessionHasNoErrors();
        $this->assertSame('9800000001', Ticket::firstOrFail()->details['number']);
    }

    public function test_the_admin_answers_with_a_remark_and_only_the_allowed_status(): void
    {
        $this->send(['type' => 'deactivation'])->assertSessionHasNoErrors();
        $ticket = Ticket::firstOrFail();
        $url = "/admin/tickets/{$ticket->id}";

        $this->signIn()
            ->put($url, ['status' => 'resolved', 'remark' => 'x'])
            ->assertSessionHasErrors('status');
        $this->signIn()
            ->put($url, ['status' => 'deactivated'])
            ->assertSessionHasErrors('remark');
        $this->signIn()
            ->put($url, ['status' => 'deactivated', 'remark' => 'Done today'])
            ->assertSessionHasNoErrors();
        $this->signIn()
            ->put($url, ['status' => 'deactivated', 'remark' => 'again'])
            ->assertSessionHas('error');

        $this->signIn($this->login)
            ->get('/partner/tickets')
            ->assertInertia(
                fn ($page) => $page
                    ->where('tickets.data.0.status', 'deactivated')
                    ->where('tickets.data.0.history.1.text', 'Done today')
                    ->has('tickets.data.0.history', 2),
            );
    }

    public function test_a_partner_cannot_answer_and_sees_only_its_own(): void
    {
        $this->send(['type' => 'billing']);
        $other = $this->person('other@beta.test', User::PARTNER, Partner::create(['code' => 'P002', 'name' => 'Beta']));

        $this->signIn($other)->get('/partner/tickets')->assertInertia(fn ($page) => $page->has('tickets.data', 0));
        $this->signIn($other)
            ->put('/admin/tickets/'.Ticket::firstOrFail()->id, ['status' => 'resolved', 'remark' => 'x'])
            ->assertRedirect('/partner');
        $this->assertSame('open', Ticket::firstOrFail()->status);
    }

    public function test_search_filters_and_excel(): void
    {
        $this->send(['type' => 'billing']);
        $this->send(['type' => 'technical']);

        $this->signIn()->get('/admin/tickets?type=billing')->assertInertia(fn ($page) => $page->has('tickets.data', 1));
        $this->signIn()->get('/admin/tickets?search=Acme&status=open')->assertInertia(fn ($page) => $page->has('tickets.data', 2));
        $this->signIn()->get('/admin/tickets?to=2020-01-01')->assertInertia(fn ($page) => $page->has('tickets.data', 0));
        $this->signIn()->get('/admin/tickets/export')->assertOk()->assertDownload();
        $this->signIn($this->login)->get('/partner/tickets/export')->assertOk()->assertDownload();
    }
}
