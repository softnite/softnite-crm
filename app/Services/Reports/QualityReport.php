<?php

namespace App\Services\Reports;

use App\Models\QualityScore;
use Illuminate\Support\Carbon;

/**
 * Agent quality: average score (out of 100) of the calls a supervisor has scored in the date range,
 * and the average for each of the 5 points (out of 20).
 */
class QualityReport
{
    public function forRange(Carbon $from, Carbon $to): array
    {
        $points = array_keys(config('crm.quality_points'));

        return QualityScore::with('call.agent:id,name')
            ->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->get()
            ->groupBy(fn (QualityScore $s) => $s->call?->agent_id ?? 0)
            ->map(function ($scores) use ($points) {
                $avgPoints = [];
                foreach ($points as $p) {
                    $avgPoints[$p] = round($scores->avg(fn ($s) => (int) ($s->marks[$p] ?? 0)), 1);
                }

                return [
                    'agent' => $scores->first()->call?->agent?->name ?? '—',
                    'scored_calls' => $scores->count(),
                    'average' => round($scores->avg('total'), 1),
                    'points' => $avgPoints,
                ];
            })
            ->sortByDesc('average')
            ->values()
            ->all();
    }
}
