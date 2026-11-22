<?php

namespace App\Services\Reports;

use App\Models\AgentStatusLog;
use App\Models\CallLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Agent productivity for one day, inside office hours (Settings: work start / end, lunch minutes —
 * default 10:00–18:30 with 30 minutes lunch = 8 hours).
 *
 *   available   time with the Available button on
 *   break       time on Break
 *   talk        time on calls
 *   idle        available − talk  (on duty, but not talking)
 *   used %      talk ÷ working hours
 */
class ProductivityReport
{
    /** $partnerId = only the agents of this partner. */
    public function forDay(Carbon $day, ?int $partnerId = null): array
    {
        [$start, $end] = $this->officeHours($day);
        $workSeconds = max(0, $end->diffInSeconds($start, true) - (int) Setting::get('lunch_minutes', 30) * 60);

        $rows = User::where('role', User::AGENT)
            ->where('is_active', true)
            ->when($partnerId, fn ($q) => $q->where('partner_id', $partnerId))
            ->orderBy('name')
            ->get()
            ->map(function (User $agent) use ($start, $end, $workSeconds) {
                $available = $this->secondsIn($agent->id, 'available', $start, $end);
                $break = $this->secondsIn($agent->id, 'break', $start, $end);
                $talk = (int) CallLog::where('agent_id', $agent->id)
                    ->whereBetween('started_at', [$start, $end])
                    ->sum('talk_seconds');

                return [
                    'agent' => $agent->name,
                    'kind' => $agent->agent_kind,
                    'available_seconds' => $available,
                    'break_seconds' => $break,
                    'talk_seconds' => $talk,
                    'idle_seconds' => max(0, $available - $talk),
                    'used_pct' => $workSeconds ? round(($talk * 100) / $workSeconds, 1) : 0,
                    'calls' => CallLog::where('agent_id', $agent->id)
                        ->whereBetween('started_at', [$start, $end])
                        ->count(),
                ];
            });

        return [
            'office' => ['start' => $start->format('H:i'), 'end' => $end->format('H:i'), 'work_seconds' => $workSeconds],
            'rows' => $rows->values(),
        ];
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function officeHours(Carbon $day): array
    {
        $start = Carbon::parse($day->toDateString().' '.Setting::get('work_start', config('crm.work_day.start')));
        $end = Carbon::parse($day->toDateString().' '.Setting::get('work_end', config('crm.work_day.end')));

        return [$start, $end];
    }

    /** Seconds this agent spent in a status, counting only the part inside [$from, $to]. */
    private function secondsIn(int $userId, string $status, Carbon $from, Carbon $to): int
    {
        return (int) AgentStatusLog::where('user_id', $userId)
            ->where('status', $status)
            ->where('started_at', '<', $to)
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', $from))
            ->get()
            ->sum(function (AgentStatusLog $log) use ($from, $to) {
                $s = $log->started_at->max($from);
                $e = ($log->ended_at ?? now())->min($to);

                return max(0, $e->getTimestamp() - $s->getTimestamp());
            });
    }
}
