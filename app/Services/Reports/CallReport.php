<?php

namespace App\Services\Reports;

use App\Models\CallLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Incoming / outgoing call summary for a date range:
 * totals, missed %, talk time, and the same numbers per agent.
 */
class CallReport
{
    public function query(Carbon $from, Carbon $to, ?string $direction = null, ?int $agentId = null): Builder
    {
        return CallLog::query()
            ->whereBetween('started_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($direction, fn ($q) => $q->where('direction', $direction))
            ->when($agentId, fn ($q) => $q->where('agent_id', $agentId));
    }

    public function summary(Carbon $from, Carbon $to, ?string $direction = null, ?int $agentId = null): array
    {
        $calls = $this->query($from, $to, $direction, $agentId)->with('agent:id,name')->get();
        $total = $calls->count();
        $missed = $calls->where('is_missed', true)->count();
        $answered = $total - $missed;
        $talk = (int) $calls->sum('talk_seconds');

        $perAgent = $calls
            ->whereNotNull('agent_id')
            ->groupBy('agent_id')
            ->map(
                fn ($rows) => [
                    'agent' => $rows->first()->agent?->name ?? '—',
                    'calls' => $rows->count(),
                    'answered' => $rows->where('is_missed', false)->count(),
                    'missed' => $rows->where('is_missed', true)->count(),
                    'talk_seconds' => (int) $rows->sum('talk_seconds'),
                ],
            )
            ->sortByDesc('calls')
            ->values();

        return [
            'total' => $total,
            'answered' => $answered,
            'missed' => $missed,
            'missed_pct' => $total ? round(($missed * 100) / $total, 1) : 0,
            'talk_seconds' => $talk,
            'avg_talk_seconds' => $answered ? (int) round($talk / $answered) : 0,
            'called_back' => $calls->where('is_missed', true)->whereNotNull('called_back_at')->count(),
            'by_status' => $calls->groupBy(fn ($c) => $c->dial_status ?? ($c->is_missed ? 'Missed' : 'Unknown'))->map->count(),
            'per_agent' => $perAgent,
        ];
    }
}
