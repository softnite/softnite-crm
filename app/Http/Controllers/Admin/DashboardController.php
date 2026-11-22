<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CallLog;
use App\Models\Lead;
use App\Models\Signup;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

/** Admin home: today at a glance — agents on duty, calls, missed calls, leads waiting. */
class DashboardController extends Controller
{
    public function index(): Response
    {
        $today = CallLog::whereDate('started_at', today());
        $callsToday = (clone $today)->count();
        $missedToday = (clone $today)->where('is_missed', true)->count();

        return Inertia::render('admin/Dashboard', [
            'stats' => [
                'agents_available' => User::where('role', User::AGENT)->where('status', 'available')->count(),
                'agents_break' => User::where('role', User::AGENT)->where('status', 'break')->count(),
                'agents_total' => User::where('role', User::AGENT)->where('is_active', true)->count(),
                'calls_today' => $callsToday,
                'missed_today' => $missedToday,
                'missed_pct' => $callsToday ? round(($missedToday * 100) / $callsToday, 1) : 0,
                'talk_minutes_today' => (int) round((clone $today)->sum('talk_seconds') / 60),
                'leads_open' => Lead::workable()->count(),
                'requests_due' => Signup::due()->count(),
                'leads_unassigned' => Lead::workable()->whereNull('assigned_to')->count(),
                'callbacks_due' => Lead::workable()->whereNotNull('reschedule_at')->where('reschedule_at', '<=', now())->count(),
            ],
            'agents' => User::where('role', User::AGENT)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'agent_code', 'agent_kind', 'status', 'status_changed_at', 'last_seen_at', 'languages']),
            'recentCalls' => CallLog::with(['lead:id,name', 'agent:id,name', 'quality'])
                ->latest('started_at')
                ->limit(8)
                ->get()
                ->map->toListArray(),
        ]);
    }
}
