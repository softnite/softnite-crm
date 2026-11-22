<?php

namespace App\Services\Reports;

use App\Models\CallLog;
use App\Models\QualityScore;
use App\Models\User;

/** Saves a person's marks for a call. Incoming calls: "call missing" is worked out, so it cannot be typed. */
class CallScore
{
    /** Points a person gives marks for. @return list<string> */
    public static function points(CallLog $call): array
    {
        $points = array_keys(config('crm.quality_points'));

        return $call->direction === 'in' ? array_values(array_diff($points, ['script'])) : $points;
    }

    /** Validation rules for the marks of this call (1 to 20 each). */
    public static function rules(CallLog $call): array
    {
        $rules = ['remarks' => ['nullable', 'string', 'max:1000']];
        foreach (self::points($call) as $point) {
            $rules["marks.$point"] = ['required', 'integer', 'min:1', 'max:20'];
        }

        return $rules;
    }

    public static function save(CallLog $call, User $by, array $data): QualityScore
    {
        $marks = array_intersect_key($data['marks'], array_flip(self::points($call)));
        $total = array_sum($marks);
        if ($call->direction === 'in' && $call->agent_id) {
            $total += QualityReport::missing($call->agent_id, [now()->startOfMonth(), now()->endOfMonth()])['marks'];
        }

        return $call->quality()->updateOrCreate(
            [],
            [
                'scored_by' => $by->id,
                'direction' => $call->direction,
                'marks' => $marks,
                'total' => (int) round($total),
                'remarks' => $data['remarks'] ?? null,
            ],
        );
    }
}
