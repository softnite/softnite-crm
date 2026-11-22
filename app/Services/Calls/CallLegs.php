<?php

namespace App\Services\Calls;

use App\Models\CallLeg;
use App\Models\CallLog;
use App\Models\User;
use App\Telephony\CallEvent;
use Illuminate\Support\Carbon;

/**
 * Keeps the parts of a call right: which agent had it, from when to when, how long on hold.
 *   fromOperator()  every update from the operator (CallRecorder calls it)
 *   hold(), resume(), handOver()  what an agent does during the call (CallControl calls them)
 */
class CallLegs
{
    public function fromOperator(CallLog $call, CallEvent $event, ?User $agent): void
    {
        if ($event->event === CallEvent::ATTENDED) {
            $this->answered($call, $agent, $event->agentNumber, $event->agentStartedAt ?? now());
        } elseif (in_array($event->event, [CallEvent::POST, CallEvent::MISSED], true)) {
            $this->over($call, $event, $agent);
        }
    }

    public function hold(CallLeg $leg): void
    {
        $leg->held_at === null && $leg->update(['held_at' => now()]);
    }

    public function resume(CallLeg $leg): void
    {
        if ($leg->held_at) {
            $leg->update(['hold_seconds' => $leg->hold_seconds + $this->seconds($leg->held_at, now()), 'held_at' => null]);
        }
    }

    /** The live call goes to another agent: this part ends now, the next one starts ringing. */
    public function handOver(CallLeg $leg, User $to, User $by, ?string $note): CallLeg
    {
        $this->close($leg, now());

        return CallLeg::create([
            'call_log_id' => $leg->call_log_id,
            'agent_id' => $to->id,
            'agent_name' => $to->name,
            'agent_number' => $to->phone_1,
            'how' => CallLeg::TRANSFER,
            'transferred_by' => $by->id,
            'note' => $note,
            'started_at' => now(),
        ]);
    }

    private function answered(CallLog $call, ?User $agent, ?string $number, Carbon $at): void
    {
        $open = $this->open($call);
        if ($open && $this->sameAgent($open, $agent, $number)) {
            $open->update(['answered_at' => $open->answered_at ?? $at, 'agent_number' => $number ?? $open->agent_number]);

            return;
        }
        if ($open) {
            $this->close($open, $at); // the operator itself moved the call
        }
        CallLeg::create([
            'call_log_id' => $call->id,
            'agent_id' => $agent?->id,
            'agent_name' => $agent?->name ?? $call->agent_name,
            'agent_number' => $number,
            'how' => $open ? CallLeg::TRANSFER : CallLeg::FIRST,
            'transferred_by' => $open?->agent_id,
            'started_at' => $open ? $at : $call->started_at ?? $at,
            'answered_at' => $at,
        ]);
    }

    private function over(CallLog $call, CallEvent $event, ?User $agent): void
    {
        $open = $this->open($call);
        if ($open) {
            $this->close($open, $event->agentEndedAt ?? ($event->endedAt ?? now()));

            return;
        }
        // The operator reported only the end: one part, from the times it sent.
        if ($event->wasAnswered() && ! $call->legs()->exists()) {
            $answered = $event->agentStartedAt ?? ($call->started_at ?? now());
            $leg = CallLeg::create([
                'call_log_id' => $call->id,
                'agent_id' => $agent?->id,
                'agent_name' => $agent?->name ?? $event->agentName,
                'agent_number' => $event->agentNumber,
                'started_at' => $call->started_at ?? $answered,
                'answered_at' => $answered,
            ]);
            $this->close($leg, $event->agentEndedAt ?? ($event->endedAt ?? $answered->copy()->addSeconds($event->talkSeconds)));
        }
    }

    private function close(CallLeg $leg, Carbon $at): void
    {
        $hold = $leg->hold_seconds + ($leg->held_at ? $this->seconds($leg->held_at, $at) : 0);
        $leg->update([
            'ended_at' => $at,
            'held_at' => null,
            'hold_seconds' => $hold,
            'talk_seconds' => $leg->answered_at ? max(0, $this->seconds($leg->answered_at, $at) - $hold) : 0,
        ]);
    }

    private function open(CallLog $call): ?CallLeg
    {
        return $call->legs()->whereNull('ended_at')->latest('id')->first();
    }

    private function sameAgent(CallLeg $leg, ?User $agent, ?string $number): bool
    {
        return $agent ? $leg->agent_id === $agent->id : $number !== null && $leg->agent_number === $number;
    }

    private function seconds(Carbon $from, Carbon $to): int
    {
        return max(0, (int) $from->diffInSeconds($to, false));
    }
}
