<?php

namespace App\Services\Calls;

use App\Models\CallLeg;
use App\Models\CallLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\Leads\LeadAssigner;
use App\Telephony\OperatorRegistry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * What an agent does during a live call: hold, resume, give it to another agent.
 * The operator does it on the phone line (and plays the Admin's hold music); only when the operator accepted,
 * it is written down (CallLegs). A transferred call takes its lead along to the new agent.
 */
class CallControl
{
    public function __construct(private OperatorRegistry $operators, private CallLegs $legs, private LeadAssigner $leads) {}

    public function available(): bool
    {
        return $this->operators->current()->canControlCalls();
    }

    /** Full address of the hold music the Admin uploaded, or null (then the operator's own music plays). */
    public static function holdMusicUrl(): ?string
    {
        $path = Setting::get('hold_audio');

        return $path ? url(Storage::disk('public')->url($path)) : null;
    }

    /** The agent's part of a call going on now. */
    public function liveLeg(User $agent): ?CallLeg
    {
        return CallLeg::live()->where('agent_id', $agent->id)->latest('id')->first();
    }

    public function hold(CallLog $call, User $agent): void
    {
        $leg = $this->talkingLeg($call, $agent);
        $this->operators->current()->controlCall('hold', $call->call_id, null, self::holdMusicUrl());
        $this->legs->hold($leg);
    }

    public function resume(CallLog $call, User $agent): void
    {
        $leg = $this->talkingLeg($call, $agent);
        $this->operators->current()->controlCall('resume', $call->call_id);
        $this->legs->resume($leg);
    }

    public function transfer(CallLog $call, User $from, User $to, ?string $note = null): CallLeg
    {
        $leg = $this->talkingLeg($call, $from);
        if (! $this->agentsFor($from)->contains(fn (User $agent) => $agent->id === $to->id && ! $agent->getAttribute('on_call'))) {
            throw new RuntimeException(__(':name cannot take a call now.', ['name' => $to->name]));
        }
        $this->operators->current()->controlCall('transfer', $call->call_id, $to->phone_1, self::holdMusicUrl());

        return DB::connection('tenant')->transaction(function () use ($call, $leg, $from, $to, $note) {
            $next = $this->legs->handOver($leg, $to, $from, $note);
            if ($call->lead) {
                $this->leads->transfer(collect([$call->lead]), $to, $note);
            }

            return $next;
        });
    }

    /** Other agents who take calls now; "on_call" marks those already talking. @return Collection<int, User> */
    public function agentsFor(User $me): Collection
    {
        $busy = CallLeg::live()->pluck('agent_id')->all();

        return User::where('role', User::AGENT)
            ->where('is_active', true)
            ->where('id', '!=', $me->id)
            ->where('agent_kind', 'human')
            ->where('status', 'available')
            ->whereNotNull('phone_1')
            ->with('groups:id,name')
            ->orderBy('name')
            ->get()
            ->filter(fn (User $agent) => $agent->mayUseApp())
            ->each(fn (User $agent) => $agent->setAttribute('on_call', in_array($agent->id, $busy, true)))
            ->values();
    }

    /** The agent must be talking on this call; the customer's line is not touched otherwise. */
    private function talkingLeg(CallLog $call, User $agent): CallLeg
    {
        if (! $this->available()) {
            throw new RuntimeException(__('Hold and transfer are not connected to your operator yet. Please tell your Admin.'));
        }
        $leg = $this->liveLeg($agent);
        if (! $leg || $leg->call_log_id !== $call->id || ! $leg->answered_at) {
            throw new RuntimeException(__('This call is not going on with you now.'));
        }

        return $leg;
    }
}
