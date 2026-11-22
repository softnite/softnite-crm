<?php

namespace App\Http\Controllers;

use App\Models\Training;
use App\Models\TrainingFile;
use App\Models\User;
use App\Services\Alerts\Alerts;
use App\Support\Languages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Training of the Admin's agents: PDF, audio and video.
 *   manager  makes a training, adds files (one language each), chooses the agents, deletes
 *   agent    sees only the trainings given to them and picks the language
 */
class TrainingController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Training', [
            'trainings' => Training::with('files', 'agents:id,name')
                ->latest('id')
                ->paginate(30)
                ->through(
                    fn (Training $training) => [
                        ...$training->toListArray(),
                        'agent_ids' => $training->agents->pluck('id'),
                        'agents' => $training->agents->pluck('name'),
                    ],
                ),
            'agents' => $this->humanAgents()
                ->orderBy('name')
                ->get()
                ->map(fn (User $agent) => ['id' => $agent->id, 'name' => $agent->name, 'hint' => $agent->agent_code]),
            'maxMb' => config('crm.training.max_mb'),
            'accept' => implode(',', array_map(fn (string $ending) => ".$ending", array_keys(TrainingFile::KINDS))),
        ]);
    }

    public function store(Request $request, Alerts $alerts): RedirectResponse
    {
        $data = $request->validate([...$this->trainingRules(), ...$this->fileRules()]);
        $training = Training::create(['title' => $data['title'], 'note' => $data['note'] ?? null]);
        $this->addFileTo($training, $request->file('file'), $data['language']);
        $this->giveTo($training, $data['agent_ids'] ?? [], $alerts);

        return back()->with('success', __('Training added.'));
    }

    /** Title, note and who sees it; no agents = nobody sees it. */
    public function update(Request $request, Training $training, Alerts $alerts): RedirectResponse
    {
        $data = $request->validate($this->trainingRules());
        $training->update(['title' => $data['title'], 'note' => $data['note'] ?? null]);
        $this->giveTo($training, $data['agent_ids'] ?? [], $alerts);

        return back()->with('success', __('Saved'));
    }

    public function destroy(Training $training): RedirectResponse
    {
        $training->delete();

        return back()->with('success', __('Deleted.'));
    }

    /** The same training in one more language, or one more kind of file. */
    public function addFile(Request $request, Training $training): RedirectResponse
    {
        $data = $request->validate($this->fileRules());
        $this->addFileTo($training, $request->file('file'), $data['language']);

        return back()->with('success', __('File added.'));
    }

    public function removeFile(Training $training, TrainingFile $file): RedirectResponse
    {
        abort_unless($file->training_id === $training->id, 404);
        $file->delete();

        return back()->with('success', __('Deleted.'));
    }

    /** Agent app: trainings given to me; the app opens them in my language when there is a file in it. */
    public function mine(Request $request): Response
    {
        $me = $request->user();

        return Inertia::render('agent/Training', [
            'trainings' => Training::whereHas('agents', fn ($q) => $q->whereKey($me->id))
                ->has('files')
                ->with('files')
                ->latest('id')
                ->get()
                ->map->toListArray(),
            // App language first, then the languages the agent speaks
            'myLanguages' => array_values(array_unique([$me->locale, ...$me->languages ?? [], 'hi', 'en'])),
        ]);
    }

    /** Open it, or ?download=1. */
    public function file(Request $request, TrainingFile $file): BinaryFileResponse
    {
        abort_unless($file->training->mayBeSeenBy($request->user()), 403);
        $path = Storage::disk('local')->path($file->path);
        abort_unless(is_file($path), 404);

        return $request->boolean('download') ? response()->download($path, $file->name) : response()->file($path);
    }

    private function addFileTo(Training $training, UploadedFile $upload, string $language): void
    {
        $training->files()->create([
            'language' => $language,
            'kind' => TrainingFile::KINDS[strtolower($upload->getClientOriginalExtension())],
            'name' => $upload->getClientOriginalName(),
            'path' => $upload->storeAs(
                'training/'.tenant('id'),
                $upload->hashName(),
                'local',
            ),
            'size' => $upload->getSize(),
        ]);
    }

    /** Agents who get it now for the first time are told. @param int[] $agentIds */
    private function giveTo(Training $training, array $agentIds, Alerts $alerts): void
    {
        $added = $training->agents()->sync($agentIds)['attached'];
        $alerts->send(
            User::whereKey($added)->get(),
            'training',
            'New training for you: :title',
            ['title' => $training->title],
            '/agent/training',
            "training:{$training->id}",
        );
    }

    private function trainingRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
            'agent_ids' => ['nullable', 'array'],
            'agent_ids.*' => ['integer', Rule::in($this->humanAgents()->pluck('id'))],
        ];
    }

    private function fileRules(): array
    {
        $endings = implode(',', array_keys(TrainingFile::KINDS));

        return [
            'language' => ['required', Rule::in(Languages::codes())],
            'file' => ['required', 'file', "extensions:$endings", $this->realTypeRule(), 'max:'.config('crm.training.max_mb') * 1024],
        ];
    }

    /** The content must be what the ending says, so a program cannot be uploaded as "lesson.pdf". */
    private function realTypeRule(): callable
    {
        return function (string $field, UploadedFile $file, callable $fail) {
            $type = (string) $file->getMimeType();
            $isMedia = str_starts_with($type, 'audio/') || str_starts_with($type, 'video/') || $type === 'application/ogg';
            $kind = TrainingFile::KINDS[strtolower($file->getClientOriginalExtension())] ?? null;
            if ($kind === 'pdf' ? $type !== 'application/pdf' : ! $isMedia) {
                $fail(__('Please choose a PDF, audio or video file.'));
            }
        };
    }

    private function humanAgents()
    {
        return User::where('role', User::AGENT)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('agent_kind')->orWhere('agent_kind', '!=', 'ai'));
    }
}
