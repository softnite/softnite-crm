<?php

namespace App\Services\Calls;

use App\Models\CallEvent as RawCallEvent;
use App\Models\CallLog;
use App\Models\Lead;
use App\Models\User;
use App\Models\VirtualNumber;
use App\Services\Billing\CallBilling;
use App\Services\Leads\LeadAssigner;
use App\Telephony\CallEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Saves every call update from the operator (any operator) into this Admin's database.
 *
 *   1. find or start the call_logs row for this call id
 *   2. fill in what this update tells us (never wipe earlier values with empty ones)
 *   3. link the agent (by the phone number the operator rang) and the lead (by the customer number);
 *      an unknown caller becomes a new "incoming" lead
 *   4. a missed call becomes a call-back task: lead status "missed_call", due now, with an agent
 *   5. a connected call that is over is charged to the wallet when the package has a per-call price
 */
class CallRecorder
{
    public function __construct(private LeadAssigner $assigner, private CallBilling $billing) {}

    public function record(CallEvent $event, array $payload, ?string $ip = null): CallLog
    {
        $log = DB::transaction(function () use ($event, $payload, $ip) {
            $callId = $event->callId !== '' ? $event->callId : 'noid-'.Str::uuid();
            $log = CallLog::lockForUpdate()->firstOrNew(['call_id' => $callId]);

            $log->fill(array_filter([
                'direction' => $event->direction,
                'dni' => $event->dni,
                'cli' => $event->cli,
                'agent_name' => $event->agentName,
                'agent_number' => $event->agentNumber,
                'dtmf' => $event->dtmf,
                'dial_status' => $event->dialStatus,
                'started_at' => $event->startedAt,
                'ended_at' => $event->endedAt,
                'agent_started_at' => $event->agentStartedAt,
                'agent_ended_at' => $event->agentEndedAt,
                'total_seconds' => $event->totalSeconds ?: null,
                'talk_seconds' => $event->talkSeconds ?: null,
                'recording_url' => $event->recordingUrl,
            ], fn ($v) => $v !== null));

            $log->last_event = $event->event;
            $log->started_at ??= now();
            $log->agent_id ??= $this->findAgent($event->agentNumber)?->id;
            $log->lead_id ??= $this->findOrCreateLead($log)?->id;

            // "missed" says it directly; "post" (call over) decides by its dial status; dial / attended change nothing.
            $log->is_missed = match ($event->event) {
                CallEvent::MISSED => true,
                CallEvent::POST => ! $event->wasAnswered(),
                default => (bool) $log->is_missed,
            };
            $log->save();

            RawCallEvent::create([
                'call_log_id' => $log->id, 'event' => $event->event, 'payload' => $payload, 'ip' => $ip, 'received_at' => now(),
            ]);

            if ($log->is_missed) {
                $this->createCallBack($log);
            } elseif ($log->lead && $event->wasAnswered()) {
                $log->lead->update(['last_called_at' => now()]);
            }

            return $log;
        });

        // 5. call over and connected → its price is taken from the wallet (once; see CallBilling)
        if ($event->event === CallEvent::POST) {
            $this->billing->charge($log);
        }

        return $log;
    }

    private function findAgent(?string $number): ?User
    {
        if (! $number) {
            return null;
        }

        return User::where('role', User::AGENT)
            ->where(fn ($q) => $q->where('phone_1', $number)->orWhere('phone_2', $number))
            ->first();
    }

    private function findOrCreateLead(CallLog $log): ?Lead
    {
        if (! $log->cli) {
            return null;
        }

        $existing = Lead::where('phone', $log->cli)->latest('id')->first();
        if ($existing) {
            return $existing;
        }

        // A new caller: the IVR key they pressed tells us the campaign (department) and language.
        $ivr = $log->dni ? VirtualNumber::where('number', $log->dni)->first()?->ivrOption($log->dtmf) : null;

        return Lead::create([
            'phone' => $log->cli,
            'source' => 'incoming',
            'source_ref' => $log->dni,
            'campaign_id' => $ivr['campaign_id'] ?? null,
            'language' => $ivr['language'] ?? null,
            'status' => Lead::STATUS_NEW,
            'assigned_to' => $log->agent_id,
        ]);
    }

    /** Missed incoming call → the lead waits for a call back, today, with an agent who can take it. */
    private function createCallBack(CallLog $log): void
    {
        $lead = $log->lead;
        if (! $lead || $lead->status === Lead::STATUS_MISSED_CALL) {
            return;
        }

        $agentId = $lead->assigned_to ?? $log->agent_id ?? $this->assigner->pickAgentFor($lead)?->id;
        $lead->update([
            'status' => Lead::STATUS_MISSED_CALL,
            'reschedule_at' => now(),
            'assigned_to' => $agentId,
        ]);
        $lead->activities()->create([
            'type' => 'call',
            'outcome' => 'missed',
            'note' => 'Missed incoming call — call back.',
            'meta' => ['call_log_id' => $log->id],
        ]);
    }
}
