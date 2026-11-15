<?php

namespace App\Services\Reports;

use App\Models\Attendance;
use App\Models\Holiday;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Monthly attendance: for each agent and each day — P (present), H (holiday), S (Sunday), A (absent)
 * or "" (future day). Present = the agent opened the app that day.
 */
class AttendanceReport
{
    public function forMonth(Carbon $month): array
    {
        $first = $month->copy()->startOfMonth();
        $days = range(1, $first->daysInMonth);
        $holidays = Holiday::whereBetween('date', [$first, $first->copy()->endOfMonth()])->get()->keyBy(fn ($h) => $h->date->day);
        $present = Attendance::whereBetween('date', [$first, $first->copy()->endOfMonth()])->get()->groupBy('user_id');

        $rows = User::where('role', User::AGENT)->orderBy('name')->get()->map(function (User $agent) use ($first, $days, $holidays, $present) {
            $mine = ($present[$agent->id] ?? collect())->keyBy(fn ($a) => $a->date->day);
            $marks = [];
            foreach ($days as $d) {
                $date = $first->copy()->day($d);
                $marks[$d] = match (true) {
                    isset($mine[$d]) => 'P',
                    $date->isFuture() => '',
                    isset($holidays[$d]) => 'H',
                    $date->isSunday() => 'S',
                    default => 'A',
                };
            }

            return [
                'user_id' => $agent->id,
                'agent' => $agent->name,
                'marks' => $marks,
                'present' => count(array_filter($marks, fn ($m) => $m === 'P')),
                'absent' => count(array_filter($marks, fn ($m) => $m === 'A')),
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
