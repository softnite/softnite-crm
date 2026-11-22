<?php

namespace Tests\Feature\Partner;

use App\Models\Alert;
use App\Models\ChatGroup;
use App\Models\LeaveRequest;
use App\Models\Partner;
use App\Models\TrainingVideo;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\AdminTestCase;

/** Partner portal → Connect (chat, groups, videos) and leave of the partner's agents (requirements.pdf p. 6-9). */
class ConnectTest extends AdminTestCase
{
    private Partner $partner;

    private User $login;

    private User $asha;

    private User $stranger;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->partner = Partner::create(['code' => 'P001', 'name' => 'Acme']);
        $this->login = $this->person('login@acme.test', User::PARTNER, $this->partner);
        $this->asha = $this->person('asha@qa.test', User::AGENT, $this->partner);
        $this->stranger = $this->person('stranger@qa.test', User::AGENT, null);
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

    public function test_a_partner_chats_only_with_its_own_agents(): void
    {
        $this->signIn($this->login)
            ->postJson("/partner/chat/{$this->asha->id}", ['body' => 'Hello'])
            ->assertOk();
        $this->signIn($this->login)
            ->postJson("/partner/chat/{$this->stranger->id}", ['body' => 'Hi'])
            ->assertForbidden();
        $this->signIn($this->login)
            ->postJson("/partner/chat/{$this->admin->id}", ['body' => 'Hi'])
            ->assertForbidden();
        $this->signIn($this->login)
            ->get('/partner/chat')
            ->assertInertia(fn ($page) => $page->has('contacts', 1)->where('contacts.0.name', 'Asha'));

        // The agent sees the message, answers, and still chats with the Admin
        $this->signIn($this->asha)->getJson('/agent/live')->assertJsonPath('chatUnread', 1);
        $this->signIn($this->asha)
            ->getJson("/agent/chat/{$this->login->id}")
            ->assertJsonPath('messages.0.body', 'Hello');
        $this->signIn($this->asha)
            ->postJson("/agent/chat/{$this->login->id}", ['body' => 'Yes'])
            ->assertOk();
        $this->signIn($this->asha)
            ->postJson("/agent/chat/{$this->admin->id}", ['body' => 'Sir'])
            ->assertOk();
        $this->signIn($this->stranger)
            ->postJson("/agent/chat/{$this->login->id}", ['body' => 'Hi'])
            ->assertForbidden();
    }

    public function test_group_chat_reaches_only_its_members(): void
    {
        $john = $this->person('john@qa.test', User::AGENT, $this->partner);
        $this->signIn($this->login)
            ->post('/partner/chat/groups', ['name' => 'Team', 'agent_ids' => [$this->stranger->id]])
            ->assertSessionHasErrors('agent_ids.0');
        $this->signIn($this->login)
            ->post('/partner/chat/groups', ['name' => 'Team', 'agent_ids' => [$this->asha->id]])
            ->assertSessionHasNoErrors();
        $group = ChatGroup::firstOrFail();

        $this->signIn($this->login)
            ->postJson("/group-chat/{$group->id}", ['body' => 'Morning'])
            ->assertOk();
        $this->signIn($this->asha)->getJson('/agent/live')->assertJsonPath('chatUnread', 1);
        $this->signIn($this->asha)
            ->getJson("/group-chat/{$group->id}")
            ->assertJsonPath('messages.0.from', 'Login');
        $this->signIn($this->asha)->getJson('/agent/live')->assertJsonPath('chatUnread', 0);
        $this->signIn($john)
            ->getJson("/group-chat/{$group->id}")
            ->assertForbidden();

        // A partner login made later is in the group too; an agent who leaves the partner is out
        $second = $this->person('second@acme.test', User::PARTNER, $this->partner);
        $this->signIn($second)
            ->getJson("/group-chat/{$group->id}")
            ->assertOk();
        $this->asha->update(['partner_id' => null]);
        $this->signIn($this->asha->fresh())
            ->getJson("/group-chat/{$group->id}")
            ->assertForbidden();
    }

    public function test_another_partner_cannot_change_a_group(): void
    {
        $group = ChatGroup::create(['partner_id' => $this->partner->id, 'name' => 'Team']);
        $other = $this->person('other@beta.test', User::PARTNER, Partner::create(['code' => 'P2', 'name' => 'Beta']));
        $agent = $this->person('b@qa.test', User::AGENT, $other->partner);

        $this->signIn($other)
            ->put("/partner/chat/groups/{$group->id}", ['name' => 'X', 'agent_ids' => [$agent->id]])
            ->assertNotFound();
        $this->signIn($other)
            ->delete("/partner/chat/groups/{$group->id}")
            ->assertNotFound();
        $this->signIn($other)
            ->getJson("/group-chat/{$group->id}")
            ->assertForbidden();
    }

    public function test_video_call_partner_to_agent_is_allowed_and_not_recorded(): void
    {
        tenant()->update(['video_enabled' => true, 'wallet_balance' => 500]);

        $start = fn (User $from, User $to) => $this->signIn($from)->postJson("/video/start/{$to->id}", ['offer' => 'sdp']);
        $start($this->login, $this->stranger)->assertForbidden();
        $start($this->login, $this->asha)->assertOk()->assertJsonPath('record', false);
        $this->signIn($this->asha)
            ->getJson('/video/incoming')
            ->assertJsonPath('call.from', 'Login')
            ->assertJsonPath('call.record', false);
    }

    public function test_training_video_is_seen_only_by_the_chosen_agents(): void
    {
        $john = $this->person('john@qa.test', User::AGENT, $this->partner);
        $file = UploadedFile::fake()->create('lesson.mp4', 900, 'video/mp4');
        $upload = fn (array $agents) => $this->signIn($this->login)->post('/partner/videos', [
            'title' => 'Lesson',
            'file' => $file,
            'agent_ids' => $agents,
        ]);
        $upload([$this->stranger->id])->assertSessionHasErrors('agent_ids.0');
        $upload([$this->asha->id])->assertSessionHasNoErrors();
        $video = TrainingVideo::firstOrFail();

        $this->signIn($this->asha)->get('/agent/videos')->assertInertia(fn ($page) => $page->has('videos', 1));
        $this->signIn($this->asha)
            ->get("/training-videos/{$video->id}")
            ->assertOk();
        $this->signIn($this->asha)
            ->get("/training-videos/{$video->id}?download=1")
            ->assertDownload('Lesson.mp4');
        $this->signIn($john)
            ->get("/training-videos/{$video->id}")
            ->assertForbidden();
        $this->signIn($john)->get('/agent/videos')->assertInertia(fn ($page) => $page->has('videos', 0));

        // Access taken back
        $this->signIn($this->login)->put("/partner/videos/{$video->id}", ['title' => 'Lesson', 'agent_ids' => []]);
        $this->signIn($this->asha)
            ->get("/training-videos/{$video->id}")
            ->assertForbidden();
        // Deleted with its file
        $this->signIn($this->login)->delete("/partner/videos/{$video->id}");
        $this->assertSame(0, TrainingVideo::count());
        Storage::disk('local')->assertMissing($video->path);
    }

    public function test_videos_are_deleted_after_90_days(): void
    {
        Storage::disk('local')->put('old.mp4', 'x');
        Storage::disk('local')->put('new.mp4', 'x');
        $old = TrainingVideo::create(['partner_id' => $this->partner->id, 'title' => 'Old', 'path' => 'old.mp4']);
        $old->forceFill(['created_at' => now()->subDays(91)])->save();
        $new = TrainingVideo::create(['partner_id' => $this->partner->id, 'title' => 'New', 'path' => 'new.mp4']);
        $new->forceFill(['created_at' => now()->subDays(89)])->save();

        $tenant = tenant();
        $this->artisan('training:clean')->assertSuccessful();
        tenancy()->initialize($tenant);

        $this->assertSame(['New'], TrainingVideo::pluck('title')->all());
        Storage::disk('local')->assertMissing('old.mp4');
    }

    public function test_a_partner_decides_the_leave_of_its_agents_and_both_sides_are_told(): void
    {
        $this->signIn($this->asha)
            ->post('/agent/leave', [
                'from_date' => now()->addDay()->toDateString(),
                'to_date' => now()->addDays(2)->toDateString(),
                'kind' => 'paid',
                'reason' => 'Wedding',
            ])
            ->assertSessionHasNoErrors();
        $leave = LeaveRequest::firstOrFail();
        $this->assertSame('leave', Alert::where('user_id', $this->login->id)->value('kind'));

        $other = $this->person('other@beta.test', User::PARTNER, Partner::create(['code' => 'P2', 'name' => 'Beta']));
        $this->signIn($other)
            ->put("/partner/leaves/{$leave->id}", ['status' => 'approved'])
            ->assertNotFound();
        $this->signIn($this->login)->get('/partner/leaves')->assertInertia(fn ($page) => $page->has('leaves.data', 1));
        $this->signIn($this->login)
            ->put("/partner/leaves/{$leave->id}", ['status' => 'rejected', 'note' => 'Busy week'])
            ->assertSessionHasNoErrors();

        $this->assertSame('rejected', $leave->fresh()->status);
        $this->signIn($this->asha)
            ->get('/agent/alerts')
            ->assertInertia(fn ($page) => $page->where('alerts.0.kind', 'leave')->where('alerts.0.new', true));
        $this->signIn($this->asha)->getJson('/agent/live')->assertJsonPath('alertUnread', 0);
    }

    public function test_leave_of_softnite_payroll_agents_is_not_decided_by_the_partner(): void
    {
        $this->asha->update(['payroll_by' => User::PAYROLL_SOFTNITE]);
        $leave = LeaveRequest::create([
            'user_id' => $this->asha->id,
            'from_date' => now()->addDay(),
            'to_date' => now()->addDay(),
            'kind' => 'paid',
            'reason' => 'x',
            'status' => 'pending',
        ]);

        $this->signIn($this->login)
            ->put("/partner/leaves/{$leave->id}", ['status' => 'approved'])
            ->assertNotFound();
    }

    public function test_papers_are_filtered_by_month_and_year(): void
    {
        foreach ([1, 2] as $month) {
            $this->signIn($this->admin)
                ->post('/admin/papers', [
                    'who' => 'partner',
                    'owner_id' => $this->partner->id,
                    'type' => 'credit_note',
                    'month' => $month,
                    'year' => 2026,
                    'file' => UploadedFile::fake()->create('note.pdf', 10, 'application/pdf'),
                ])
                ->assertSessionHasNoErrors();
        }

        $this->signIn($this->login)
            ->get('/partner/billing?month=2&year=2026&type=credit_note')
            ->assertInertia(fn ($page) => $page->has('documents', 1)->where('documents.0.period', '02/2026'));
    }
}
