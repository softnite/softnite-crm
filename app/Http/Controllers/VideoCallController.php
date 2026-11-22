<?php

namespace App\Http\Controllers;

use App\Models\GroupCall;
use App\Models\User;
use App\Models\VideoCall;
use App\Services\Alerts\Push;
use App\Services\Billing\VideoCallBilling;
use App\Services\Video\GroupCalls;
use App\Services\Video\RecordingStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Video calls (browser to browser, WebRTC). The server only:
 *   1. passes the caller's "offer" to the other person and their "answer" back (the browsers then talk directly),
 *   2. tells each side when the call is answered or ended (the screens ask every 1–4 seconds),
 *   3. stores the recording that the manager's browser uploads in small pieces while the call runs;
 *      after the call it is moved to Cloudflare R2 and kept for 15 days (Services/Video/RecordingStore, video:clean).
 * Paid service: the Master Admin switches it on per Admin and sets ₹ per minute; minutes are taken from the
 * Admin's wallet when the call ends, and a call stops when the balance is used up (Services/Billing/VideoCallBilling).
 * Same rule as chat (User::canTalkTo). Only calls with a manager are recorded; calls of a partner with an agent are not.
 */
class VideoCallController extends Controller
{
    /** STUN / TURN servers the browsers use to find each other (config crm.video). */
    public function config(): JsonResponse
    {
        return response()->json(['iceServers' => config('crm.video.ice_servers')]);
    }

    public function start(Request $request, User $user, VideoCallBilling $billing, Push $push): JsonResponse
    {
        $me = $request->user();
        abort_unless($me->canTalkTo($user), 403);
        if ($reason = $billing->cannotStartReason()) {
            return response()->json(['message' => __($reason)], 402);
        }
        $data = $request->validate(['offer' => ['required', 'string', 'max:20000']]);

        // Only one live call per person: close anything old that is still open.
        VideoCall::whereIn('status', ['ringing', 'active'])
            ->where(fn ($q) => $q->whereIn('caller_id', [$me->id, $user->id])->orWhereIn('callee_id', [$me->id, $user->id]))
            ->update(['status' => 'ended', 'ended_at' => now()]);

        $call = VideoCall::create(['caller_id' => $me->id, 'callee_id' => $user->id, 'offer' => $data['offer']]);
        $push->later(
            $user,
            (string) tenant('company_name'),
            __(':name is calling you on video.', ['name' => $me->name], $user->locale),
            $user->homeUrl(),
        );

        return response()->json(['id' => $call->id, 'record' => $me->isManager()]);
    }

    /** Is someone calling me, or inviting me to a group call? (asked every few seconds by every screen) */
    public function incoming(Request $request, GroupCalls $groupCalls): JsonResponse
    {
        $invitation = $groupCalls->invitationFor($request->user());
        $group = $invitation
            ? ['id' => $invitation->id, 'title' => $invitation->title, 'from' => $invitation->starter?->name]
            : null;
        $call = VideoCall::with('caller:id,name,role,agent_code')
            ->where('callee_id', $request->user()->id)
            ->where('status', 'ringing')
            ->latest('id')
            ->first();
        $call?->expireIfUnanswered();

        if (! $call || $call->status !== 'ringing') {
            return response()->json(['call' => null, 'group' => $group]);
        }

        return response()->json([
            'group' => $group,
            'call' => [
                'id' => $call->id,
                'from' => $call->caller->name,
                'from_code' => $call->caller->agent_code,
                'offer' => $call->offer,
                'record' => $request->user()->isManager() && ! $call->caller->isManager(),
            ],
        ]);
    }

    public function answer(Request $request, VideoCall $call): JsonResponse
    {
        abort_unless($call->callee_id === $request->user()->id, 403);
        $call->expireIfUnanswered();
        abort_unless($call->status === 'ringing', 409, 'This call has ended.');
        $data = $request->validate(['answer' => ['required', 'string', 'max:20000']]);

        $call->update(['answer' => $data['answer'], 'status' => 'active', 'answered_at' => now()]);

        return response()->json(['ok' => true]);
    }

    /** The caller asks this until the call is answered; both sides ask it during the call to see if it ended. */
    public function status(Request $request, VideoCall $call, VideoCallBilling $billing): JsonResponse
    {
        abort_unless($call->involves($request->user()), 403);
        $call->expireIfUnanswered();
        $billing->stopIfNoBalance($call);

        return response()->json([
            'status' => $call->status,
            'reason' => $call->end_reason,
            'answer' => $call->caller_id === $request->user()->id ? $call->answer : null,
        ]);
    }

    /** Hang up, decline or cancel. */
    public function end(Request $request, VideoCall $call): JsonResponse
    {
        $me = $request->user();
        abort_unless($call->involves($me), 403);

        if (in_array($call->status, ['ringing', 'active'], true)) {
            $status = $call->status === 'active' ? 'ended' : ($me->id === $call->callee_id ? 'declined' : 'missed');
            $call->update(['status' => $status, 'ended_at' => now()]);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * One piece (a few seconds) of the recording, sent in order: ?seq=0, 1, 2 …
     * Only the manager in the call uploads; pieces are added to one .webm file.
     */
    public function recordChunk(Request $request, VideoCall $call): JsonResponse
    {
        $me = $request->user();
        abort_unless($call->involves($me) && $me->isManager(), 403);
        $request->validate(['seq' => ['required', 'integer', 'min:0'], 'chunk' => ['required', 'file', 'max:5120']]);

        if ((int) $request->input('seq') !== $call->recording_chunks) {
            return response()->json(['expected' => $call->recording_chunks], 409);
        }
        $limit = config('crm.video.max_recording_mb') * 1024 * 1024;
        if ($call->recording_bytes > $limit || $call->recording_disk !== 'local') {
            return response()->json(['full' => true], 413);
        }

        $path = $call->recording_path ?? 'video-calls/'.tenant('id')."/call-{$call->id}.webm";
        $bytes = file_get_contents($request->file('chunk')->getRealPath());
        $full = Storage::disk('local')->path($path);
        if (! is_dir(dirname($full))) {
            mkdir(dirname($full), 0775, true);
        }
        file_put_contents($full, $bytes, FILE_APPEND | LOCK_EX);

        $call->update([
            'recording_path' => $path,
            'recording_chunks' => $call->recording_chunks + 1,
            'recording_bytes' => $call->recording_bytes + strlen($bytes),
        ]);

        return response()->json(['ok' => true]);
    }

    /** Managers: list of video calls with their recordings. */
    public function index(RecordingStore $store, VideoCallBilling $billing): Response
    {
        $calls = VideoCall::with(['caller:id,name', 'callee:id,name'])
            ->latest('id')
            ->paginate(30);

        return Inertia::render('admin/VideoCalls', [
            'calls' => $calls->through(
                fn (VideoCall $c) => [
                    'id' => $c->id,
                    'caller' => $c->caller?->name,
                    'callee' => $c->callee?->name,
                    'status' => $c->status,
                    'at' => $c->created_at?->toIso8601String(),
                    'seconds' => $c->seconds(),
                    'has_recording' => $store->exists($c),
                    'size_mb' => round($c->recording_bytes / 1048576, 1),
                    'minutes' => $c->charged_minutes,
                    'amount' => (float) $c->charged_amount,
                ],
            ),
            'groupCalls' => GroupCall::with('starter:id,name')
                ->withCount(['people as joined_count' => fn ($q) => $q->whereNotNull('joined_at')])
                ->latest('id')
                ->limit(30)
                ->get()
                ->map(
                    fn (GroupCall $c) => [
                        'id' => $c->id,
                        'title' => $c->title,
                        'starter' => $c->starter?->name,
                        'people' => $c->joined_count,
                        'open' => $c->isOpen(),
                        'at' => $c->created_at?->toIso8601String(),
                        'minutes' => $c->charged_minutes,
                        'amount' => (float) $c->charged_amount,
                    ],
                ),
            'keepDays' => config('crm.video.keep_days'),
            'rate' => $billing->rate(),
            'balance' => (float) $billing->tenant()->wallet_balance,
            'enabled' => $billing->isEnabled(),
        ]);
    }

    /** Play a recording (managers only, routes are in the manager group). */
    public function recording(VideoCall $call, RecordingStore $store): BinaryFileResponse|RedirectResponse
    {
        abort_unless($store->exists($call), 404);
        if ($link = $store->cloudLink($call)) {
            return redirect()->away($link); // short-lived signed R2 link
        }

        return response()->file(Storage::disk('local')->path($call->recording_path), ['Content-Type' => 'video/webm']);
    }
}
