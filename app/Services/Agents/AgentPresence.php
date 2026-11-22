<?php

namespace App\Services\Agents;

use App\Models\AgentStatusLog;
use App\Models\Attendance;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Agent time:
 *   seen()       every request from the agent app → last seen now + today's attendance
 *   setStatus()  the Available / Break button → closes the old period, opens a new one
 *
 * Idle time in reports = time "available" minus time on calls.
 */
class AgentPresence
{
    public const STATUSES = ['available', 'break', 'offline'];

    public function seen(User $agent): void
    {
        // Write at most once a minute per agent, so polling does not hammer the database.
        if ($agent->last_seen_at && $agent->last_seen_at->gt(now()->subMinute())) {
            return;
        }
        $agent->forceFill(['last_seen_at' => now()])->saveQuietly();

        $day = Attendance::firstOrCreate(
            ['user_id' => $agent->id, 'date' => today()->toDateString()],
            ['first_in' => now(), 'status' => 'present'],
        );
        $day->update(['last_out' => now()]);
    }

    public function setStatus(User $agent, string $status): void
    {
        if (! in_array($status, self::STATUSES, true) || $agent->status === $status) {
            return;
        }

        DB::transaction(function () use ($agent, $status) {
            AgentStatusLog::where('user_id', $agent->id)
                ->whereNull('ended_at')
                ->update(['ended_at' => now()]);
            AgentStatusLog::create(['user_id' => $agent->id, 'status' => $status, 'started_at' => now()]);
            $agent->forceFill(['status' => $status, 'status_changed_at' => now()])->saveQuietly();
        });
    }
}
