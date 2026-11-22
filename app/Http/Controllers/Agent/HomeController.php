<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\ChatController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\NoticeController;
use App\Models\AppAdvert;
use App\Models\CallLog;
use App\Models\Campaign;
use App\Models\Lead;
use App\Models\User;
use App\Services\Agents\AgentPresence;
use App\Services\Alerts\Alerts;
use App\Services\Calls\CallControl;
use App\Support\Languages;
use App\Telephony\CallEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The agent's phone app (PWA): my leads, Available / Break button, incoming call pop-up, my calls.
 * Every number on these screens is masked.
 */
class HomeController extends Controller
{
    /** Outgoing leads of one campaign or all; callers are on the Incoming screen. */
    public function index(Request $request): Response
    {
        $me = $request->user();
        $campaignId = $request->integer('campaign') ?: null;
        $mine = Lead::workable()
            ->where('assigned_to', $me->id)
            ->where('source', '!=', 'incoming')
            ->when($campaignId, fn ($q) => $q->where('campaign_id', $campaignId))
            ->with('campaign:id,name');

        return Inertia::render('agent/Home', [
            ...$this->callBacks(clone $mine),
            'fresh' => (clone $mine)->where('status', Lead::STATUS_NEW)->oldest('id')->limit(100)->get()->map->toAgentArray(),
            'again' => (clone $mine)
                ->whereIn('status', ['not_connected', 'not_answered'])
                ->oldest('last_called_at')
                ->limit(50)
                ->get()
                ->map->toAgentArray(),
            'today' => [
                'calls' => CallLog::where('agent_id', $me->id)->whereDate('started_at', today())->count(),
                'talk_seconds' => (int) CallLog::where('agent_id', $me->id)
                    ->whereDate('started_at', today())
                    ->sum('talk_seconds'),
                'done' => $me->leads()->whereDate('updated_at', today())->whereNotIn('status', Lead::OPEN_STATUSES)->count(),
            ],
            'campaigns' => Campaign::whereHas('leads', fn ($q) => $q->workable()->where('assigned_to', $me->id))
                ->orderBy('name')
                ->get(['id', 'name']),
            'campaignId' => $campaignId,
            'adverts' => AppAdvert::where('is_active', true)->latest('id')->limit(5)->get()->map->toListArray(),
        ]);
    }

    /** Callers given to me: what still needs work, and the last answered ones with their result. */
    public function incoming(Request $request): Response
    {
        $mine = Lead::where('assigned_to', $request->user()->id)
            ->where('source', 'incoming')
            ->where('is_invalid', false)
            ->with('campaign:id,name');

        return Inertia::render('agent/Incoming', [
            ...$this->callBacks((clone $mine)->workable()),
            'open' => (clone $mine)
                ->workable()
                ->where('status', '!=', 'reschedule')
                ->latest('id')
                ->limit(100)
                ->get()
                ->map->toAgentArray(),
            'done' => (clone $mine)
                ->whereNotIn('status', Lead::OPEN_STATUSES)
                ->latest('updated_at')
                ->limit(50)
                ->get()
                ->map->toAgentArray(),
        ]);
    }

    /** Promised call-backs: due now, and later. */
    private function callBacks(Builder $leads): array
    {
        $promised = $leads->whereNotNull('reschedule_at')->orderBy('reschedule_at')->limit(50);

        return [
            'due' => (clone $promised)
                ->where('reschedule_at', '<=', now()->addMinutes(15))
                ->get()
                ->map->toAgentArray(),
            'later' => (clone $promised)
                ->where('reschedule_at', '>', now()->addMinutes(15))
                ->get()
                ->map->toAgentArray(),
        ];
    }

    /**
     * Polled every few seconds by the app:
     *   ringing   a call that rings on my phone right now (pop-up with the lead)
     *   call      the call I am talking on (or that is being transferred to me), for the hold / transfer buttons
     *   dueCount  call-backs that are due now
     */
    public function live(Request $request, CallControl $control): JsonResponse
    {
        $me = $request->user();
        $ringing = CallLog::with('lead.campaign')
            ->where('agent_id', $me->id)
            ->where('last_event', CallEvent::DIAL)
            ->where('updated_at', '>=', now()->subMinutes(2))
            ->latest('updated_at')
            ->first();

        return response()->json([
            'call' => $this->callNow($me, $control),
            'status' => $me->status,
            'ringing' => $ringing
                ? [
                    'call_id' => $ringing->id,
                    'event' => $ringing->last_event,
                    'lead' => $ringing->lead?->toAgentArray(),
                    'dtmf' => $ringing->dtmf,
                ]
                : null,
            'dueCount' => Lead::workable()
                ->where('assigned_to', $me->id)
                ->whereNotNull('reschedule_at')
                ->where('reschedule_at', '<=', now())
                ->count(),
            'chatUnread' => ChatController::unreadFor($me),
            'noticeUnread' => NoticeController::unreadFor($me),
            'alertUnread' => Alerts::unreadFor($me),
        ]);
    }

    private function callNow(User $me, CallControl $control): ?array
    {
        $leg = $control->liveLeg($me)?->load('call.lead.campaign', 'transferredBy:id,name');

        return $leg
            ? [
                'id' => $leg->call_log_id,
                'lead' => $leg->call->lead?->toAgentArray(),
                'direction' => $leg->call->direction,
                'answered_at' => $leg->answered_at?->toIso8601String(),
                'on_hold' => $leg->held_at !== null,
                'from' => $leg->transferredBy?->name,
                'note' => $leg->note,
                'can_control' => $control->available(),
            ]
            : null;
    }

    public function status(Request $request, AgentPresence $presence): RedirectResponse
    {
        $request->validate(['status' => ['required', Rule::in(['available', 'break'])]]);
        $presence->setStatus($request->user(), $request->input('status'));

        return back();
    }

    public function language(Request $request): RedirectResponse
    {
        $request->validate(['locale' => ['required', Rule::in(Languages::codes())]]);
        $request->user()->update(['locale' => $request->input('locale')]);

        return back();
    }

    public function calls(Request $request): Response
    {
        return Inertia::render('agent/Calls', [
            'calls' => CallLog::with('lead:id,name')
                ->where(
                    fn ($q) => $q
                        ->where('agent_id', $request->user()->id)
                        ->orWhereHas('legs', fn ($leg) => $leg->where('agent_id', $request->user()->id)),
                )
                ->latest('started_at')
                ->limit(100)
                ->get()
                ->map->toListArray(),
        ]);
    }
}
