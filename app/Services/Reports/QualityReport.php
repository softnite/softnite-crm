<?php

namespace App\Services\Reports;

use App\Models\AiCallReview;
use App\Models\CallLog;
use App\Models\QualityScore;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Agent quality: the 5 points (each out of 20, config crm.quality_points) and the total out of 100.
 * Two separate results: scored by people (partner or supervisor), and scored by AI.
 * "Call missing" of incoming calls is counted by the software: 20 marks × answered ÷ received.
 */
class QualityReport
{
    /** Rows for all agents, or only for the agents of one partner. */
    public function forRange(Carbon $from, Carbon $to, ?int $partnerId = null): array
    {
        $range = [$from->copy()->startOfDay(), $to->copy()->endOfDay()];
        $people = QualityScore::with('call:id,agent_id,direction')->whereBetween('created_at', $range)->get();
        $ai = AiCallReview::with('call:id,agent_id,direction')
            ->where('status', 'done')
            ->whereBetween('created_at', $range)
            ->get();

        return User::where('role', User::AGENT)
            ->when($partnerId, fn ($q) => $q->where('partner_id', $partnerId))
            ->orderBy('name')
            ->get(['id', 'name', 'agent_code'])
            ->map(function (User $agent) use ($people, $ai, $range) {
                $ofAgent = fn ($score) => $score->call?->agent_id === $agent->id;
                $missing = self::missing($agent->id, $range);

                return [
                    'agent' => $agent->name,
                    'agent_code' => $agent->agent_code,
                    'missing' => $missing,
                    'people' => $this->averages($people->filter($ofAgent), $missing['marks']),
                    'ai' => $this->averages($ai->filter($ofAgent), $missing['marks']),
                ];
            })
            ->filter(fn (array $row) => $row['people'] || $row['ai'] || $row['missing']['received'])
            ->values()
            ->all();
    }

    /**
     * Incoming calls an agent received and missed, and the marks for it.
     *
     * @param  array{0: Carbon, 1: Carbon}  $range
     * @return array{received: int, missed: int, percent: float, marks: float}
     */
    public static function missing(int $agentId, array $range): array
    {
        $calls = CallLog::where('agent_id', $agentId)->where('direction', 'in')->whereBetween('started_at', $range);
        $received = (clone $calls)->count();
        $missed = (clone $calls)->where('is_missed', true)->count();

        return [
            'received' => $received,
            'missed' => $missed,
            'percent' => $received ? round(($missed * 100) / $received, 1) : 0,
            'marks' => $received ? round((20 * ($received - $missed)) / $received, 1) : 20,
        ];
    }

    private function averages(Collection $scores, float $missingMarks): ?array
    {
        if ($scores->isEmpty()) {
            return null;
        }
        $points = [];
        foreach (array_keys(config('crm.quality_points')) as $point) {
            $given = $scores->filter(fn ($score) => isset($score->marks[$point]));
            $points[$point] = $given->isEmpty() ? null : round($given->avg(fn ($score) => (int) $score->marks[$point]), 1);
        }

        return [
            'calls' => $scores->count(),
            'points' => $points,
            'missing_marks' => $missingMarks,
            'total' => round($scores->avg('total'), 1),
        ];
    }
}
