<?php

namespace App\Http\Controllers;

use App\Models\TrainingVideo;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Training videos.
 *   partner  uploads, chooses the agents, takes the access back, deletes
 *   agent    watches and downloads the videos shared with them
 * Videos older than crm.training_videos.keep_days (90) are deleted by training:clean.
 */
class TrainingVideoController extends Controller
{
    public function index(Request $request): Response
    {
        $me = $request->user();
        if ($me->isAgent()) {
            $mine = TrainingVideo::where('partner_id', $me->partner_id)
                ->whereHas('agents', fn ($q) => $q->whereKey($me->id))
                ->latest('id')
                ->get();

            return Inertia::render('agent/Videos', ['videos' => $mine->map->toListArray()]);
        }

        return Inertia::render('partner/Videos', [
            'videos' => TrainingVideo::where('partner_id', $me->partner_id)
                ->with('agents:id,name')
                ->latest('id')
                ->get()
                ->map(
                    fn (TrainingVideo $video) => [
                        ...$video->toListArray(),
                        'agent_ids' => $video->agents->pluck('id'),
                        'agents' => $video->agents->pluck('name'),
                    ],
                ),
            'agents' => $me->partner
                ->agents()
                ->orderBy('name')
                ->get()
                ->map(fn (User $agent) => ['id' => $agent->id, 'name' => $agent->name, 'hint' => $agent->agent_code]),
            'keepDays' => config('crm.training_videos.keep_days'),
            'maxMb' => config('crm.training_videos.max_mb'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'file' => ['required', 'file', 'mimes:mp4,webm,mov', 'max:'.config('crm.training_videos.max_mb') * 1024],
            ...$this->agentRules($request),
        ]);
        $video = TrainingVideo::create([
            'partner_id' => $request->user()->partner_id,
            'title' => $data['title'],
            'path' => $request->file('file')->store('training-videos/'.tenant('id'), 'local'),
            'size' => $request->file('file')->getSize(),
        ]);
        $video->agents()->sync($data['agent_ids'] ?? []);

        return back()->with('success', __('Video uploaded.'));
    }

    /** Title and who may watch; no agents = the access is taken back from all. */
    public function update(Request $request, TrainingVideo $video): RedirectResponse
    {
        abort_unless($video->partner_id === $request->user()->partner_id, 404);
        $data = $request->validate(['title' => ['required', 'string', 'max:120'], ...$this->agentRules($request)]);
        $video->update(['title' => $data['title']]);
        $video->agents()->sync($data['agent_ids'] ?? []);

        return back()->with('success', __('Saved'));
    }

    public function destroy(Request $request, TrainingVideo $video): RedirectResponse
    {
        abort_unless($video->partner_id === $request->user()->partner_id, 404);
        $video->delete();

        return back()->with('success', __('Video deleted.'));
    }

    /** Play it, or ?download=1. */
    public function file(Request $request, TrainingVideo $video): BinaryFileResponse
    {
        abort_unless($video->mayBeWatchedBy($request->user()), 403);
        $path = Storage::disk('local')->path($video->path);
        abort_unless(is_file($path), 404);

        return $request->boolean('download')
            ? response()->download($path, $video->title.'.'.pathinfo($path, PATHINFO_EXTENSION))
            : response()->file($path);
    }

    private function agentRules(Request $request): array
    {
        return [
            'agent_ids' => ['nullable', 'array'],
            'agent_ids.*' => ['integer', Rule::in($request->user()->partner->agents()->pluck('users.id'))],
        ];
    }
}
