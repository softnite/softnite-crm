<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** From / to dates and the month of a report, checked; an earlier "to" is swapped with "from". */
trait ReadsDates
{
    /**
     * @param  int  $days  without dates: today and this many days before
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function range(Request $request, int $days): array
    {
        $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        $from = Carbon::parse($request->input('from') ?: today()->subDays($days)->toDateString());
        $to = Carbon::parse($request->input('to') ?: today()->toDateString());

        return $from->gt($to) ? [$to, $from] : [$from, $to];
    }

    /** First day of ?month=2026-11, or of this month. */
    protected function month(Request $request): Carbon
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        return Carbon::parse(($request->input('month') ?: today()->format('Y-m')).'-01');
    }
}
