<?php

namespace App\Services\Reports;

use App\Models\AgentStatusLog;
use App\Models\CallLog;
use App\Models\Holiday;
use App\Models\Setting;
use App\Models\User;
use App\Services\Agents\WorkCalendar;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Agent productivity for one or more days, inside office hours (Settings: work start / end, lunch minutes —
 * default 10:00–18:30 with 30 minutes lunch = 8 hours).
 *
 *   available   time with the Available button on
 *   break       time on Break
 *   talk        time on calls
 *   idle        available − talk  (on duty, but not talking)
 *   idle %, used %   part of the working hours (weekly offs and holidays not counted)
 */
class ProductivityReport
{
    /** At most this many days in one report. */
    public const MAX_DAYS = 62;

    /** $partnerId = only the agents of this partner. */
    public function forRange(Carbon $from, Carbon $to, ?int $partnerId = null): array
    {
        $days = collect(CarbonPeriod::create($from->copy()->startOfDay(), $to->copy()->startOfDay()))
            ->take(self::MAX_DAYS)
            ->map(fn ($day) => $this->officeHours($day->toDateString()));
        $secondsADay = $this->workSeconds($days->first() ?? $this->officeHours($from->toDateString()));
        $holidays = Holiday::whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->get()
            ->map(fn (Holiday $holiday) => $holiday->date->toDateString());

        $rows = User::where('role', User::AGENT)
            ->where('is_active', true)
            ->when($partnerId, fn ($q) => $q->where('partner_id', $partnerId))
            ->orderBy('name')
            ->get()
            ->map(fn (User $agent) => $this->row($agent, $days, $secondsADay, $holidays));

        [$start, $end] = $this->officeHours($from->toDateString());

        return [
            'office' => ['start' => $start->format('H:i'), 'end' => $end->format('H:i'), 'work_seconds' => $secondsADay],
            'rows' => $rows->values(),
        ];
    }

    /** @param Collection<int, array{0: Carbon, 1: Carbon}> $days office hours of each day */
    private function row(User $agent, Collection $days, int $secondsADay, Collection $holidays): array
    {
        $first = $days->first()[0];
        $last = $days->last()[1];
        $logs = AgentStatusLog::where('user_id', $agent->id)
            ->where('started_at', '<', $last)
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', $first))
            ->get();
        $calls = CallLog::where('agent_id', $agent->id)
            ->whereBetween('started_at', [$first, $last])
            ->get(['started_at', 'talk_seconds']);

        $sum = ['available' => 0, 'break' => 0, 'talk' => 0, 'calls' => 0, 'days' => 0];
        foreach ($days as [$start, $end]) {
            $inHours = $calls->filter(fn (CallLog $call) => $call->started_at->between($start, $end));
            $sum['available'] += $this->secondsIn($logs->where('status', 'available'), $start, $end);
            $sum['break'] += $this->secondsIn($logs->where('status', 'break'), $start, $end);
            $sum['talk'] += (int) $inHours->sum('talk_seconds');
            $sum['calls'] += $inHours->count();
            $isOff = WorkCalendar::isWeeklyOff($agent, $start) || $holidays->contains($start->toDateString());
            $sum['days'] += $isOff ? 0 : 1;
        }
        $work = max(1, $sum['days']) * $secondsADay;
        $idle = max(0, $sum['available'] - $sum['talk']);
        $percent = fn (int $seconds) => $work ? round(($seconds * 100) / $work, 1) : 0;

        return [
            'agent' => $agent->name,
            'kind' => $agent->agent_kind,
            'work_seconds' => $work,
            'available_seconds' => $sum['available'],
            'break_seconds' => $sum['break'],
            'talk_seconds' => $sum['talk'],
            'idle_seconds' => $idle,
            'idle_pct' => $percent($idle),
            'used_pct' => $percent($sum['talk']),
            'calls' => $sum['calls'],
        ];
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function officeHours(string $date): array
    {
        return [
            Carbon::parse("$date ".Setting::get('work_start', config('crm.work_day.start'))),
            Carbon::parse("$date ".Setting::get('work_end', config('crm.work_day.end'))),
        ];
    }

    /** Office hours without lunch. @param array{0: Carbon, 1: Carbon} $hours */
    private function workSeconds(array $hours): int
    {
        return (int) max(0, $hours[1]->diffInSeconds($hours[0], true) - (int) Setting::get('lunch_minutes', 30) * 60);
    }

    /** Seconds of these status periods, counting only the part inside [$from, $to]. */
    private function secondsIn(Collection $logs, Carbon $from, Carbon $to): int
    {
        return (int) $logs->sum(function (AgentStatusLog $log) use ($from, $to) {
            $start = $log->started_at->max($from);
            $end = ($log->ended_at ?? now())->min($to);

            return max(0, $end->getTimestamp() - $start->getTimestamp());
        });
    }
}
