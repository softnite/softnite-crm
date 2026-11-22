<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/** Indian financial year: 1 April → 31 March. */
class FinancialYear
{
    public static function start(?Carbon $date = null): Carbon
    {
        $date ??= Carbon::today();
        $year = $date->month >= 4 ? $date->year : $date->year - 1;

        return Carbon::create($year, 4, 1)->startOfDay();
    }

    public static function end(?Carbon $date = null): Carbon
    {
        return static::start($date)->addYear()->subDay();
    }

    /** e.g. "26-27" */
    public static function label(?Carbon $date = null): string
    {
        $start = static::start($date);

        return $start->format('y').'-'.$start->copy()->addYear()->format('y');
    }
}
