<?php

namespace App\Services\Agents;

use App\Models\AgentHoliday;
use App\Models\Attendance;
use App\Models\CallLeg;
use App\Models\Holiday;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Which days an agent works, for attendance, salary and the wallet refund of absent days.
 *   off      the agent's weekly off, a holiday of the office, or a holiday given to this agent
 *   present  the agent opened the app, or answered a call on the phone
 */
class WorkCalendar
{
    /** @return list<int> 1 = Monday … 7 = Sunday */
    public static function weeklyOff(User $agent): array
    {
        return $agent->weekly_off ?: [7];
    }

    public static function isWeeklyOff(User $agent, Carbon $day): bool
    {
        return in_array($day->dayOfWeekIso, self::weeklyOff($agent), true);
    }

    public function isOff(User $agent, Carbon $day): bool
    {
        return self::isWeeklyOff($agent, $day) ||
            Holiday::whereDate('date', $day)->exists() ||
            AgentHoliday::where('user_id', $agent->id)->whereDate('date', $day)->exists();
    }

    public function wasPresent(User $agent, Carbon $day): bool
    {
        return Attendance::where('user_id', $agent->id)->whereDate('date', $day)->exists() ||
            CallLeg::where('agent_id', $agent->id)->whereNotNull('answered_at')->whereDate('answered_at', $day)->exists();
    }

    /**
     * Days of a month each agent was present: [agent id => [day => true]].
     *
     * @return array<int, array<int, true>>
     */
    public function presentDays(Carbon $first, Carbon $last): array
    {
        $days = [];
        foreach (Attendance::whereBetween('date', [$first, $last])->get(['user_id', 'date']) as $row) {
            $days[$row->user_id][$row->date->day] = true;
        }
        $answered = CallLeg::whereNotNull('agent_id')
            ->whereBetween('answered_at', [$first->copy()->startOfDay(), $last->copy()->endOfDay()])
            ->get(['agent_id', 'answered_at']);
        foreach ($answered as $leg) {
            $days[$leg->agent_id][$leg->answered_at->day] = true;
        }

        return $days;
    }
}
