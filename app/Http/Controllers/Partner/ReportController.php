<?php

namespace App\Http\Controllers\Partner;

use App\Exports\ArrayExport;
use App\Exports\ReportFiles;
use App\Http\Controllers\Controller;
use App\Models\CallLog;
use App\Models\Campaign;
use App\Models\Lead;
use App\Services\Reports\AttendanceReport;
use App\Services\Reports\CallScore;
use App\Services\Reports\LeadResults;
use App\Services\Reports\ProductivityReport;
use App\Services\Reports\QualityReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Partner portal → Reports, only about the partner's own leads and agents:
 * outgoing and incoming leads (summary → list → recording and score), quality, productivity, attendance. All with Excel.
 */
class ReportController extends Controller
{
    private const LEAD_FILTERS = ['agent_id', 'campaign_id', 'status', 'from', 'to'];

    /** $direction = out | in */
    public function leads(Request $request, string $direction, LeadResults $results): Response
    {
        $partner = $request->user()->partner;
        $filters = $request->only(self::LEAD_FILTERS);

        return Inertia::render('partner/LeadReport', [
            'direction' => $direction,
            'summary' => $results->summary($partner, $direction, array_diff_key($filters, ['status' => 1])),
            'statuses' => LeadResults::STATUSES[$direction],
            'outcomes' => config('crm.outcomes'),
            'campaigns' => Campaign::where('partner_id', $partner->id)
                ->orderBy('name')
                ->get(['id', 'name']),
            'agents' => $partner
                ->agents()
                ->orderBy('name')
                ->get(['users.id', 'users.name']),
            'filters' => $filters,
            // The list is read only after a status was clicked
            'leads' => $request->filled('status')
                ? $results
                    ->leads($partner, $direction, $filters)
                    ->paginate(30)
                    ->withQueryString()
                    ->through(fn (Lead $lead) => $this->leadRow($lead))
                : null,
            'qualityPoints' => config('crm.quality_points'),
        ]);
    }

    public function exportLeads(Request $request, string $direction, LeadResults $results): BinaryFileResponse
    {
        $outcomes = config('crm.outcomes');
        $rows = $results
            ->summary($request->user()->partner, $direction, $request->only('agent_id', 'campaign_id', 'from', 'to'))
            ->map(
                fn (array $row) => [
                    $row['agent'],
                    $row['agent_code'],
                    $row['group'],
                    $row['campaign'],
                    $row['total'],
                    ...collect($row['statuses'])->flatMap(fn (array $s) => [$s['count'], $s['percent'].'%'])->values(),
                ],
            )
            ->all();
        $headings = ['Agent', 'Agent ID', 'Group', 'Campaign', 'Leads'];
        foreach (LeadResults::STATUSES[$direction] as $status) {
            array_push($headings, $outcomes[$status], '%');
        }

        return Excel::download(
            new ArrayExport($headings, $rows),
            $direction === 'in' ? 'incoming-leads.xlsx' : 'outgoing-leads.xlsx',
        );
    }

    /** The partner's marks for a call of its own lead. */
    public function score(Request $request, CallLog $call): RedirectResponse
    {
        abort_unless(
            $call->lead &&
                Lead::forPartner($request->user()->partner)
                    ->whereKey($call->lead_id)
                    ->exists(),
            404,
        );
        $score = CallScore::save($call, $request->user(), $request->validate(CallScore::rules($call)));

        return back()->with('success', __('Score saved: :total / 100', ['total' => $score->total]));
    }

    public function quality(Request $request, QualityReport $report): Response
    {
        [$from, $to] = $this->range($request);

        return Inertia::render('admin/reports/Quality', [
            'base' => '/partner/reports/quality',
            'rows' => $report->forRange($from, $to, $request->user()->partner_id),
            'points' => config('crm.quality_points'),
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
        ]);
    }

    public function exportQuality(Request $request, QualityReport $report): BinaryFileResponse
    {
        [$from, $to] = $this->range($request);

        return ReportFiles::quality($report->forRange($from, $to, $request->user()->partner_id));
    }

    public function productivity(Request $request, ProductivityReport $report): Response
    {
        $day = Carbon::parse($request->input('date', today()->toDateString()));

        return Inertia::render('admin/reports/Productivity', [
            'base' => '/partner/reports/productivity',
            'report' => $report->forDay($day, $request->user()->partner_id),
            'date' => $day->toDateString(),
        ]);
    }

    public function exportProductivity(Request $request, ProductivityReport $report): BinaryFileResponse
    {
        $day = Carbon::parse($request->input('date', today()->toDateString()));

        return ReportFiles::productivity($report->forDay($day, $request->user()->partner_id), $day);
    }

    public function attendance(Request $request, AttendanceReport $report): Response
    {
        $month = Carbon::parse(($request->input('month') ?: today()->format('Y-m')).'-01');

        return Inertia::render('admin/reports/Attendance', [
            'base' => '/partner/reports/attendance',
            'report' => $report->forMonth($month, $request->user()->partner_id),
        ]);
    }

    public function exportAttendance(Request $request, AttendanceReport $report): BinaryFileResponse
    {
        $month = Carbon::parse(($request->input('month') ?: today()->format('Y-m')).'-01');

        return ReportFiles::attendance($report->forMonth($month, $request->user()->partner_id));
    }

    private function leadRow(Lead $lead): array
    {
        $call = $lead->calls->first(fn (CallLog $c) => $c->recording_url !== null) ?? $lead->calls->first();

        return [
            'id' => $lead->id,
            'name' => $lead->name ?: 'Customer',
            'phone' => $lead->maskedPhone(),
            'status' => $lead->status,
            'agent' => $lead->agent?->name,
            'campaign' => $lead->campaign?->name,
            'state' => $lead->state,
            'address' => $lead->address,
            'product' => $lead->product,
            'updated_at' => $lead->updated_at?->toIso8601String(),
            'call' => $call
                ? [
                    'id' => $call->id,
                    'direction' => $call->direction,
                    'has_recording' => (bool) $call->recording_url,
                    'points' => CallScore::points($call),
                    'marks' => $call->quality?->marks,
                    'total' => $call->quality?->total,
                    'remarks' => $call->quality?->remarks,
                ]
                : null,
        ];
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function range(Request $request): array
    {
        return [
            Carbon::parse($request->input('from', today()->subDays(29)->toDateString())),
            Carbon::parse($request->input('to', today()->toDateString())),
        ];
    }
}
