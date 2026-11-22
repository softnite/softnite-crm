<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ArrayExport;
use App\Http\Controllers\Controller;
use App\Models\Remittance;
use App\Models\TdsCertificate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin → Accounts: what partners entered.
 *   remittances   payments: Received / Not received
 *   tds           TDS certificates: Accepted / Rejected
 * Every answer needs a remark, which the partner sees.
 */
class PartnerMoneyController extends Controller
{
    public function remittances(Request $request): Response
    {
        $filters = $request->only('search', 'status', 'from', 'to');

        return Inertia::render('admin/Remittances', [
            'remittances' => Remittance::filtered($filters)
                ->with('partner')
                ->latest('id')
                ->paginate(30)
                ->withQueryString()
                ->through(fn (Remittance $r) => $r->toListArray()),
            'statuses' => Remittance::STATUSES,
            'filters' => $filters,
        ]);
    }

    public function decideRemittance(Request $request, Remittance $remittance): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['received', 'not_received'])],
            'admin_remark' => ['required', 'string', 'max:500'],
        ]);
        $remittance->update($data + ['decided_at' => now()]);

        return back()->with('success', __('Saved.'));
    }

    public function remittanceSlip(Remittance $remittance): StreamedResponse
    {
        abort_if($remittance->slip_path === null, 404);

        return Storage::disk('local')->download($remittance->slip_path);
    }

    public function exportRemittances(Request $request): BinaryFileResponse
    {
        $rows = Remittance::filtered($request->only('search', 'status', 'from', 'to'))
            ->with('partner')
            ->latest('id')
            ->get()
            ->map(
                fn (Remittance $r) => [
                    $r->partner->code,
                    $r->partner->name,
                    (float) $r->amount,
                    $r->transaction_id,
                    Remittance::MODES[$r->mode] ?? $r->mode,
                    $r->paid_on->format('d-m-Y'),
                    $r->remark,
                    Remittance::STATUSES[$r->status],
                    $r->admin_remark,
                    $r->decided_at?->format('d-m-Y H:i'),
                ],
            )
            ->all();
        $headings = [
            'Partner ID',
            'Partner',
            'Amount',
            'Transaction ID',
            'Mode',
            'Paid on',
            'Remark',
            'Status',
            'Our remark',
            'Answered on',
        ];

        return Excel::download(new ArrayExport($headings, $rows), 'bank-remittances.xlsx');
    }

    public function tds(Request $request): Response
    {
        $filters = $request->only('search', 'status', 'month', 'year');

        return Inertia::render('admin/TdsCertificates', [
            'certificates' => TdsCertificate::filtered($filters)
                ->with('partner')
                ->latest('id')
                ->paginate(30)
                ->withQueryString()
                ->through(fn (TdsCertificate $c) => $c->toListArray()),
            'statuses' => TdsCertificate::STATUSES,
            'filters' => $filters,
        ]);
    }

    public function decideTds(Request $request, TdsCertificate $certificate): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['accepted', 'rejected'])],
            'admin_remark' => ['required', 'string', 'max:500'],
        ]);
        $certificate->update($data + ['decided_at' => now()]);

        return back()->with('success', __('Saved.'));
    }

    public function tdsFile(TdsCertificate $certificate): StreamedResponse
    {
        return Storage::disk('local')->download($certificate->path);
    }

    public function exportTds(Request $request): BinaryFileResponse
    {
        $rows = TdsCertificate::filtered($request->only('search', 'status', 'month', 'year'))
            ->with('partner')
            ->latest('id')
            ->get()
            ->map(
                fn (TdsCertificate $c) => [
                    $c->partner->code,
                    $c->partner->name,
                    $c->month,
                    $c->year,
                    $c->remark,
                    TdsCertificate::STATUSES[$c->status],
                    $c->admin_remark,
                    $c->decided_at?->format('d-m-Y H:i'),
                ],
            )
            ->all();
        $headings = ['Partner ID', 'Partner', 'Month', 'Year', 'Remark', 'Status', 'Our remark', 'Answered on'];

        return Excel::download(new ArrayExport($headings, $rows), 'tds-certificates.xlsx');
    }
}
