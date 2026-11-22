<?php

namespace App\Exports;

use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The quality, productivity and attendance reports as Excel files (Admin and partner portal). */
class ReportFiles
{
    public static function quality(array $rows): BinaryFileResponse
    {
        $points = config('crm.quality_points');
        $lines = [];
        foreach ($rows as $row) {
            foreach (['people' => 'Partner / supervisor', 'ai' => 'AI'] as $by => $label) {
                if ($row[$by]) {
                    $lines[] = [
                        $row['agent'],
                        $row['agent_code'],
                        $label,
                        $row[$by]['calls'],
                        ...array_values($row[$by]['points']),
                        $row['missing']['missed'],
                        $row['missing']['percent'].'%',
                        $row[$by]['total'],
                    ];
                }
            }
        }
        $headings = [
            'Agent',
            'Agent ID',
            'Scored by',
            'Calls',
            ...array_values($points),
            'Calls missed',
            'Missed %',
            'Total / 100',
        ];

        return Excel::download(new ArrayExport($headings, $lines), 'agent-quality.xlsx');
    }

    public static function productivity(array $report, Carbon $day): BinaryFileResponse
    {
        $minutes = fn (int $seconds) => round($seconds / 60);
        $work = max(1, $report['office']['work_seconds']);
        $rows = collect($report['rows'])
            ->map(
                fn (array $r) => [
                    $r['agent'],
                    $minutes($r['available_seconds']),
                    $minutes($r['talk_seconds']),
                    $minutes($r['idle_seconds']),
                    round(($r['idle_seconds'] * 100) / $work, 1).'%',
                    $minutes($r['break_seconds']),
                    $r['calls'],
                    $r['used_pct'].'%',
                ],
            )
            ->all();
        $headings = ['Agent', 'Available (min)', 'Talk (min)', 'Idle (min)', 'Idle %', 'Break (min)', 'Calls', 'Used %'];

        return Excel::download(new ArrayExport($headings, $rows), 'productivity-'.$day->format('Y-m-d').'.xlsx');
    }

    public static function attendance(array $report): BinaryFileResponse
    {
        $rows = collect($report['rows'])
            ->map(
                fn (array $r) => [
                    $r['agent'],
                    $r['agent_code'],
                    $r['leave'],
                    $r['off'],
                    $r['absent'],
                    $r['working_days'],
                    ...array_values($r['marks']),
                ],
            )
            ->all();
        $headings = ['Agent', 'Agent ID', 'Leave', 'Holiday / weekly off', 'Absent', 'Working days', ...$report['days']];

        return Excel::download(new ArrayExport($headings, $rows), "attendance-{$report['month']}.xlsx");
    }
}
