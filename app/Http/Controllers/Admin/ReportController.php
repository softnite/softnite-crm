<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ReportFiles;
use App\Http\Controllers\Concerns\ReadsDates;
use App\Http\Controllers\Controller;
use App\Services\Reports\AttendanceReport;
use App\Services\Reports\CallReport;
use App\Services\Reports\ProductivityReport;
use App\Services\Reports\QualityReport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The four reports: calls (incoming / outgoing), quality, productivity & idle time, attendance. */
class ReportController extends Controller
{
    use ReadsDates;

    public function calls(Request $request, CallReport $report): Response
    {
        [$from, $to] = $this->range($request, 6);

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

    public function exportQuality(Request $request, QualityReport $report): BinaryFileResponse
    {
        [$from, $to] = $this->range($request, 29);

        return ReportFiles::quality($report->forRange($from, $to));
    }

    public function exportProductivity(Request $request, ProductivityReport $report): BinaryFileResponse
    {
        [$from, $to] = $this->range($request, 0);

        return ReportFiles::productivity($report->forRange($from, $to));
    }

    public function exportAttendance(Request $request, AttendanceReport $report): BinaryFileResponse
    {
        return ReportFiles::attendance($report->forMonth($this->month($request)));
    }

    public function productivity(Request $request, ProductivityReport $report): Response
    {
        [$from, $to] = $this->range($request, 0);

        return Inertia::render('admin/reports/Productivity', [
            'report' => $report->forRange($from, $to),
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ]);
    }

    public function attendance(Request $request, AttendanceReport $report): Response
    {
        return Inertia::render('admin/reports/Attendance', ['report' => $report->forMonth($this->month($request))]);
    }
}
