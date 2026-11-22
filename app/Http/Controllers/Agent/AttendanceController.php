<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\Payslip;
use App\Services\Reports\AttendanceReport;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** Agent app → Attendance: my month (present, leave, holidays, weekly offs) and the month's salary. */
class AttendanceController extends Controller
{
    public function index(Request $request, AttendanceReport $report): Response
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = Carbon::createFromFormat('!Y-m', $request->input('month') ?: now()->format('Y-m'));
        $me = $request->user();
        $data = $report->forMonth($month, agentId: $me->id);
        $slip = Payslip::where('user_id', $me->id)->where('month', $month->format('Y-m'))->first();

        return Inertia::render('agent/Attendance', [
            'month' => $month->format('Y-m'),
            'firstWeekday' => $month->dayOfWeekIso,
            'holidays' => $data['holidays'],
            'row' => $data['rows'][0] ?? null,
            'slip' => $slip ? [...$slip->toArray(), 'deductions' => $slip->deductions()] : null,
        ]);
    }
}
