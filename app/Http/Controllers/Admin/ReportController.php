<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Reports\AttendanceReport;
use App\Services\Reports\CallReport;
use App\Services\Reports\ProductivityReport;
use App\Services\Reports\QualityReport;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** The four reports: calls (incoming / outgoing), quality, productivity & idle time, attendance. */
class ReportController extends Controller
{
    public function calls(Request $request, CallReport $report): Response
    {
        [$from, $to] = $this->range($request);

        return Inertia::render('admin/reports/Calls', [
            'incoming' => $report->summary($from, $to, 'in'),
            'outgoing' => $report->summary($from, $to, 'out'),
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ]);
    }

    public function quality(Request $request, QualityReport $report): Response
    {
        [$from, $to] = $this->range($request, 29);

        return Inertia::render('admin/reports/Quality', [
            'rows' => $report->forRange($from, $to),
            'points' => config('crm.quality_points'),
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ]);
    }

    public function productivity(Request $request, ProductivityReport $report): Response
    {
        $day = Carbon::parse($request->input('date', today()->toDateString()));

        return Inertia::render('admin/reports/Productivity', [
            'report' => $report->forDay($day),
            'date' => $day->toDateString(),
        ]);
    }

    public function attendance(Request $request, AttendanceReport $report): Response
    {
        $month = Carbon::parse(($request->input('month') ?: today()->format('Y-m')).'-01');

        return Inertia::render('admin/reports/Attendance', ['report' => $report->forMonth($month)]);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function range(Request $request, int $defaultDays = 6): array
    {
        return [
            Carbon::parse($request->input('from', today()->subDays($defaultDays)->toDateString())),
            Carbon::parse($request->input('to', today()->toDateString())),
        ];
    }
}
