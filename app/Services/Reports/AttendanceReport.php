<?php

namespace App\Services\Reports;

use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\Agents\WorkCalendar;
use Illuminate\Support\Carbon;

/**
 * Monthly attendance: for each agent and each day — P (present), L (approved paid leave), U (approved unpaid leave),
 * H (holiday), W (weekly off), A (absent) or "" (future day). Present = the agent opened the app or answered a call.
 * For salary, A and U are not paid; everything else is.
 */
class AttendanceReport
{
    public function __construct(private WorkCalendar $calendar) {}

    /** $partnerId = only the agents of this partner; $agentId = only this agent. */
    public function forMonth(Carbon $month, ?int $partnerId = null, ?int $agentId = null): array
    {
        $first = $month->copy()->startOfMonth();
        $days = range(1, $first->daysInMonth);
        $holidays = Holiday::whereBetween('date', [$first, $first->copy()->endOfMonth()])
            ->get()
            ->keyBy(fn ($h) => $h->date->day);
        $present = $this->calendar->presentDays($first, $first->copy()->endOfMonth());
        $leaves = LeaveRequest::approvedBetween($first, $first->copy()->endOfMonth())
            ->get()
            ->groupBy('user_id');

        $rows = User::where('role', User::AGENT)
            ->with(['holidays' => fn ($q) => $q->whereBetween('date', [$first, $first->copy()->endOfMonth()])])
            ->when($partnerId, fn ($q) => $q->where('partner_id', $partnerId))
            ->when($agentId, fn ($q) => $q->whereKey($agentId))
            ->orderBy('name')
            ->get()
            ->map(function (User $agent) use ($first, $days, $holidays, $present, $leaves) {
                $mine = $present[$agent->id] ?? [];
                $myHolidays = $agent->holidays->keyBy(fn ($h) => $h->date->day);
                $myLeaves = $leaves[$agent->id] ?? collect();
                $marks = [];
                foreach ($days as $d) {
                    $date = $first->copy()->day($d);
                    $marks[$d] = match (true) {
                        isset($mine[$d]) => 'P',
                        ($leave = $myLeaves->first(fn ($l) => $date->between($l->from_date, $l->to_date))) !== null => $leave->kind === 'unpaid' ? 'U' : 'L',
                        $date->isFuture() => '',
                        isset($holidays[$d]) || isset($myHolidays[$d]) => 'H',
                        WorkCalendar::isWeeklyOff($agent, $date) => 'W',
                        default => 'A',
                    };
                }

                return [
                    'user_id' => $agent->id,
                    'agent' => $agent->name,
                    'agent_code' => $agent->agent_code,
                    'marks' => $marks,
                    'present' => count(array_filter($marks, fn ($m) => $m === 'P')),
                    'absent' => count(array_filter($marks, fn ($m) => in_array($m, ['A', 'U'], true))),
                    'leave' => count(array_filter($marks, fn ($m) => in_array($m, ['L', 'U'], true))),
                    'off' => count(array_filter($marks, fn ($m) => in_array($m, ['H', 'W'], true))),
                    // Days of the month minus leave and absent days
                    'working_days' => count($marks) - count(array_filter($marks, fn ($m) => in_array($m, ['L', 'U', 'A'], true))),
                ];
            });

        return [
            'month' => $first->format('Y-m'),
            'days' => $days,
            'holidays' => $holidays->map(fn ($h) => $h->name),
            'rows' => $rows->values(),
        ];
    }
}
