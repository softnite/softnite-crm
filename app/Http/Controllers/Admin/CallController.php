<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CallLeg;
use App\Models\CallLog;
use App\Models\Group;
use App\Models\User;
use App\Services\Reports\CallReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Call log with recordings, and quality scoring (5 points × 20 marks). */
class CallController extends Controller
{
    public function index(Request $request, CallReport $report): Response
    {
        $from = Carbon::parse($request->input('from', today()->subDays(6)->toDateString()));
        $to = Carbon::parse($request->input('to', today()->toDateString()));
        $direction = $request->input('direction') ?: null;
        $agentId = $request->integer('agent_id') ?: null;

        $calls = $report
            ->query($from, $to, $direction, $agentId)
            ->when($request->input('missed') === '1', fn ($q) => $q->where('is_missed', true))
            ->with(['lead:id,name', 'agent:id,name', 'quality', 'aiReview'])
            ->withCount(['legs as transfers_count' => fn ($q) => $q->where('how', CallLeg::TRANSFER)])
            ->latest('started_at')
            ->paginate(50)
            ->withQueryString()
            ->through(
                fn (CallLog $c) => [...$c->toListArray(), 'marks' => $c->quality?->marks, 'remarks' => $c->quality?->remarks],
            );

        return Inertia::render('admin/Calls', [
            'calls' => $calls,
            'summary' => $report->summary($from, $to, $direction, $agentId),
            'filters' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'direction' => $direction,
                'agent_id' => $agentId,
                'missed' => $request->input('missed'),
            ],
            'agents' => User::where('role', User::AGENT)
                ->orderBy('name')
                ->get(['id', 'name']),
            'qualityPoints' => config('crm.quality_points'),
        ]);
    }

    /** Everything that happened in one call: which agent, when, how long, hold, and who transferred it to whom. */
    public function steps(CallLog $call): JsonResponse
    {
        return response()->json([
            ...$call->load('lead:id,name', 'agent:id,name')->toListArray(),
            'department' => Group::find($call->group_id)?->name,
            'language' => $call->language,
            'ended_at' => $call->ended_at?->toIso8601String(),
            'steps' => $call
                ->legs()
                ->with('agent:id,name', 'transferredBy:id,name')
                ->get()
                ->map(fn (CallLeg $leg) => $leg->toStep()),
        ]);
    }

    /**
     * Play a recording through our server, so the operator's link is never shown in the browser
     * and only logged-in managers can listen.
     */
    public function recording(CallLog $call): StreamedResponse
    {
        abort_unless($call->safeRecordingUrl(), 404);

        return response()->stream(
            function () use ($call) {
                $response = Http::withOptions(['stream' => true])
                    ->timeout(60)
                    ->get($call->safeRecordingUrl());
                $body = $response->toPsrResponse()->getBody();
                while (! $body->eof()) {
                    echo $body->read(8192);
                    flush();
                }
            },
            200,
            ['Content-Type' => 'audio/wav', 'Cache-Control' => 'private, max-age=3600'],
        );
    }

    public function score(Request $request, CallLog $call): RedirectResponse
    {
        $points = array_keys(config('crm.quality_points'));
        $rules = ['remarks' => ['nullable', 'string', 'max:1000']];
        foreach ($points as $p) {
            $rules["marks.$p"] = ['required', 'integer', 'min:0', 'max:20'];
        }
        $data = $request->validate($rules);

        $call->quality()->updateOrCreate(
            [],
            [
                'scored_by' => $request->user()->id,
                'marks' => $data['marks'],
                'total' => array_sum($data['marks']),
                'remarks' => $data['remarks'] ?? null,
            ],
        );

        return back()->with('success', 'Score saved: '.array_sum($data['marks']).' / 100');
    }
}
