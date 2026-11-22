<?php

namespace App\Services\Alerts;

use App\Models\CallLeg;
use App\Models\CallLog;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\Partner;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Looks at the agents every few minutes (alerts:watch) and tells
 *   the agent    a promised call-back is due now
 *   the partner  its agent is idle for 20 minutes with leads waiting, missed an incoming call, or missed a call-back
 */
class AgentWatch
{
    private const IDLE_MINUTES = 20;

    /** A call-back not done this long after the promised time counts as missed. */
    private const CALLBACK_LATE_MINUTES = 15;

    public function __construct(private Alerts $alerts) {}

    public function run(): void
    {
        $this->callbacksDue();
        foreach (Partner::where('is_active', true)->with('logins')->get() as $partner) {
            $logins = $partner->logins->where('is_active', true);
            if ($logins->isEmpty()) {
                continue;
            }
            $agents = $partner->agents()->where('is_active', true)->get();
            $this->idleAgents($agents, $logins);
            $this->missedCalls($partner, $logins);
            $this->missedCallbacks($agents, $logins);
        }
    }

    private function callbacksDue(): void
    {
        $leads = Lead::workable()
            ->where('status', 'reschedule')
            ->whereNotNull('assigned_to')
            ->whereBetween('reschedule_at', [now()->subDay(), now()])
            ->with('agent')
            ->get();
        foreach ($leads as $lead) {
            if ($lead->agent) {
                $this->alerts->send(
                    [$lead->agent],
                    'callback_due',
                    'Call back :customer now.',
                    ['customer' => $lead->name ?: 'Customer'],
                    "/agent/leads/{$lead->id}",
                    "due:{$lead->id}:{$lead->reschedule_at->timestamp}",
                );
            }
        }
    }

    /** @param iterable<User> $agents  @param iterable<User> $logins */
    private function idleAgents(iterable $agents, iterable $logins): void
    {
        if (! $this->isOfficeTime()) {
            return;
        }
        foreach ($agents as $agent) {
            $waiting = Lead::workable()->where('assigned_to', $agent->id)->count();
            if ($waiting > 0 && $this->isIdle($agent)) {
                $this->alerts->send(
                    $logins,
                    'idle',
                    ':agent is idle for more than 20 minutes. :count leads are waiting.',
                    ['agent' => $agent->name, 'count' => $waiting],
                    '/partner/reports/productivity',
                    "idle:{$agent->id}:".now()->format('Y-m-d-H'), // at most once an hour
                );
            }
        }
    }

    /** Available for 20 minutes, with no call and no lead worked on in that time. */
    private function isIdle(User $agent): bool
    {
        $since = now()->subMinutes(self::IDLE_MINUTES);
        $busy =
            CallLeg::where('agent_id', $agent->id)
                ->where(
                    fn ($q) => $q
                        ->where('started_at', '>=', $since)
                        ->orWhere('ended_at', '>=', $since)
                        ->orWhere(
                            fn ($live) => $live
                                ->whereNotNull('answered_at')
                                ->whereNull('ended_at')
                                ->where('started_at', '>=', today()),
                        ),
                )
                ->exists() ||
            CallLog::where('agent_id', $agent->id)->where('updated_at', '>=', $since)->exists() ||
            LeadActivity::where('user_id', $agent->id)->where('created_at', '>=', $since)->exists();

        return $agent->status === 'available' && $agent->status_changed_at?->lte($since) && ! $busy;
    }

    /** @param iterable<User> $logins */
    private function missedCalls(Partner $partner, iterable $logins): void
    {
        $calls = CallLog::where('direction', 'in')
            ->where('is_missed', true)
            ->where('started_at', '>=', now()->subHour())
            ->where(
                fn ($q) => $q
                    ->whereHas('agent', fn ($agent) => $agent->where('partner_id', $partner->id))
                    ->orWhereHas('lead', fn ($lead) => $lead->forPartner($partner)),
            )
            ->with('agent:id,name', 'lead:id,name')
            ->get();
        foreach ($calls as $call) {
            $this->alerts->send(
                $logins,
                'missed_call',
                ':agent missed an incoming call of :customer.',
                ['agent' => $call->agent->name ?? '—', 'customer' => $call->lead?->name ?: 'Customer'],
                '/partner/calls',
                "missed:{$call->id}",
            );
        }
    }

    /** @param iterable<User> $agents  @param iterable<User> $logins */
    private function missedCallbacks(iterable $agents, iterable $logins): void
    {
        foreach ($agents as $agent) {
            $late = Lead::workable()
                ->where('assigned_to', $agent->id)
                ->where('status', 'reschedule')
                ->whereBetween('reschedule_at', [now()->subDay(), now()->subMinutes(self::CALLBACK_LATE_MINUTES)])
                ->get();
            foreach ($late as $lead) {
                $this->alerts->send(
                    $logins,
                    'missed_callback',
                    ':agent did not call back :customer at the promised time.',
                    ['agent' => $agent->name, 'customer' => $lead->name ?: 'Customer'],
                    '/partner/leads',
                    "late:{$lead->id}:{$lead->reschedule_at->timestamp}",
                );
            }
        }
    }

    private function isOfficeTime(): bool
    {
        $day = config('crm.work_day');
        $start = Carbon::parse(Setting::get('work_start') ?: $day['start']);
        $end = Carbon::parse(Setting::get('work_end') ?: $day['end']);

        return now()->between($start, $end);
    }
}
