<?php

namespace Tests\Feature\Admin;

use App\Models\Alert;
use App\Models\Training;
use App\Models\TrainingFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\AdminTestCase;

/** Admin → Training: PDF, audio and video for chosen agents, in several languages (owner, 22 Nov 2026). */
class TrainingTest extends AdminTestCase
{
    private User $asha;

    private User $john;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->asha = $this->person('asha@qa.test');
        $this->john = $this->person('john@qa.test');
    }

    private function person(string $email, array $more = []): User
    {
        return User::create($more + [
            'name' => ucfirst(strtok($email, '@')),
            'role' => User::AGENT,
            'email' => $email,
            'password' => 'agent-pass',
            'agent_kind' => 'human',
            'is_active' => true,
            'locale' => 'kn',
            'languages' => ['hi'],
        ]);
    }

    private function pdf(string $name = 'lesson.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF");
    }

    /** A real file (a fake one would report the type of its name). */
    private function programNamedPdf(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'crm');
        file_put_contents($path, '<?php echo 1;');

        return new UploadedFile($path, 'lesson.pdf', null, null, true);
    }

    private function add(array $data = []): TestResponse
    {
        return $this->signIn($this->admin)->post('/admin/training', $data + [
            'title' => 'How to greet',
            'language' => 'hi',
            'file' => $this->pdf(),
            'agent_ids' => [$this->asha->id],
        ]);
    }

    public function test_only_the_chosen_agents_see_the_training(): void
    {
        $this->add()->assertSessionHasNoErrors();
        $file = TrainingFile::firstOrFail();

        $this->signIn($this->asha)->get('/agent/training')->assertInertia(fn ($page) => $page->has('trainings', 1)->where('myLanguages.0', 'kn'));
        $this->signIn($this->asha)->get("/training-files/{$file->id}")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->signIn($this->asha)->get("/training-files/{$file->id}?download=1")->assertDownload('lesson.pdf');
        $this->signIn($this->john)->get('/agent/training')->assertInertia(fn ($page) => $page->has('trainings', 0));
        $this->signIn($this->john)->get("/training-files/{$file->id}")->assertForbidden();
    }

    public function test_several_agents_are_chosen_and_the_access_is_taken_back(): void
    {
        $this->add(['agent_ids' => [$this->asha->id, $this->john->id]])->assertSessionHasNoErrors();
        $training = Training::firstOrFail();
        $this->assertEqualsCanonicalizing([$this->asha->id, $this->john->id], $training->agents->pluck('id')->all());

        $this->signIn($this->admin)
            ->put("/admin/training/{$training->id}", ['title' => 'New title', 'agent_ids' => [$this->john->id]])
            ->assertSessionHasNoErrors();
        $this->signIn($this->asha)->get('/training-files/'.TrainingFile::firstOrFail()->id)->assertForbidden();
        $this->signIn($this->john)->get('/agent/training')->assertInertia(fn ($page) => $page->where('trainings.0.title', 'New title'));
    }

    public function test_each_agent_is_told_once(): void
    {
        $this->add();
        $training = Training::firstOrFail();
        $give = fn (array $ids) => $this->signIn($this->admin)->put("/admin/training/{$training->id}", ['title' => 'How to greet', 'agent_ids' => $ids]);
        $give([$this->asha->id, $this->john->id]);
        $give([]);
        $give([$this->asha->id, $this->john->id]);

        $this->assertSame(1, Alert::where('user_id', $this->asha->id)->where('kind', 'training')->count());
        $this->assertSame(1, Alert::where('user_id', $this->john->id)->where('kind', 'training')->count());
    }

    public function test_the_same_training_in_more_languages_and_kinds(): void
    {
        $this->add();
        $training = Training::firstOrFail();
        $send = fn (string $language, UploadedFile $file) => $this->signIn($this->admin)
            ->post("/admin/training/{$training->id}/files", ['language' => $language, 'file' => $file]);
        $send('kn', UploadedFile::fake()->create('lesson.mp3', 300, 'audio/mpeg'))->assertSessionHasNoErrors();
        $send('kn', UploadedFile::fake()->create('lesson.mp4', 300, 'video/mp4'))->assertSessionHasNoErrors();

        $this->assertSame(
            [['hi', 'pdf'], ['kn', 'audio'], ['kn', 'video']],
            $training->files()->orderBy('id')->get()->map(fn ($f) => [$f->language, $f->kind])->all(),
        );
        $this->signIn($this->asha)->get('/agent/training')->assertInertia(fn ($page) => $page->has('trainings.0.files', 3));
    }

    public function test_wrong_files_languages_and_agents_are_refused(): void
    {
        $this->add(['file' => UploadedFile::fake()->create('program.exe', 5)])->assertSessionHasErrors('file');
        $this->add(['file' => $this->programNamedPdf()])->assertSessionHasErrors('file');
        $this->add(['file' => UploadedFile::fake()->create('big.mp4', 101 * 1024, 'video/mp4')])->assertSessionHasErrors('file');
        $this->add(['language' => 'xx'])->assertSessionHasErrors('language');
        $this->add(['agent_ids' => [$this->admin->id]])->assertSessionHasErrors('agent_ids.0');
        $this->add(['agent_ids' => [$this->person('robot@qa.test', ['agent_kind' => 'ai'])->id]])->assertSessionHasErrors('agent_ids.0');
        $this->assertSame(0, Training::count());
    }

    public function test_deleting_removes_the_files_from_the_disk(): void
    {
        $this->add();
        $training = Training::firstOrFail();
        $file = $training->files()->firstOrFail();
        Storage::disk('local')->assertExists($file->path);

        $this->signIn($this->admin)->delete("/admin/training/{$training->id}");
        $this->assertSame([0, 0], [Training::count(), TrainingFile::count()]);
        Storage::disk('local')->assertMissing($file->path);
    }

    public function test_a_file_can_be_removed_only_through_its_own_training(): void
    {
        $this->add();
        $this->add(['title' => 'Second']);
        [$first, $second] = Training::orderBy('id')->get();
        $file = $first->files()->firstOrFail();

        $this->signIn($this->admin)->delete("/admin/training/{$second->id}/files/{$file->id}")->assertNotFound();
        $this->signIn($this->admin)->delete("/admin/training/{$first->id}/files/{$file->id}")->assertSessionHasNoErrors();
        $this->assertSame(0, $first->files()->count());
    }

    public function test_sub_admin_needs_the_menu_and_partners_see_nothing(): void
    {
        $this->add();
        $file = TrainingFile::firstOrFail();
        $sub = $this->person('sub@qa.test', ['role' => User::SUB_ADMIN, 'menus' => ['leads']]);
        $this->signIn($sub)->get('/admin/training')->assertRedirect('/admin');
        $this->signIn($sub)->get("/training-files/{$file->id}")->assertForbidden();
        $sub->update(['menus' => ['training']]);
        $this->signIn($sub->fresh())->get('/admin/training')->assertOk();
        $this->signIn($sub->fresh())->get("/training-files/{$file->id}")->assertOk();

        $partner = $this->person('p@acme.test', ['role' => User::PARTNER]);
        $this->signIn($partner)->get("/training-files/{$file->id}")->assertForbidden();
    }
}
