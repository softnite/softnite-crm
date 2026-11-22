<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Models\Remittance;
use App\Models\TdsCertificate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Partner portal → Accounts: payments it made (bank remittance) and TDS certificates it uploads. Only its own. */
class MoneyController extends Controller
{
    private const FILE_RULES = ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'];

    public function remittances(Request $request): Response
    {
        return Inertia::render('partner/Remittances', [
            'remittances' => Remittance::where('partner_id', $request->user()->partner_id)
                ->with('partner')
                ->latest('id')
                ->paginate(30)
                ->through(fn (Remittance $r) => $r->toListArray()),
            'modes' => Remittance::MODES,
            'statuses' => Remittance::STATUSES,
        ]);
    }

    public function storeRemittance(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1', 'max:100000000'],
            'transaction_id' => ['required', 'string', 'max:60'],
            'mode' => ['required', Rule::in(array_keys(Remittance::MODES))],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'remark' => ['nullable', 'string', 'max:500'],
            'slip' => ['nullable', ...self::FILE_RULES],
        ]);
        Remittance::create([
            ...collect($data)->except('slip')->all(),
            'partner_id' => $request->user()->partner_id,
            'slip_path' => $request->file('slip')?->store('remittances/'.tenant('id'), 'local'),
            'created_by' => $request->user()->id,
        ]);

        return back()->with('success', __('Payment sent to the call center for checking.'));
    }

    public function remittanceSlip(Request $request, Remittance $remittance): StreamedResponse
    {
        abort_unless($remittance->partner_id === $request->user()->partner_id && $remittance->slip_path !== null, 404);

        return Storage::disk('local')->download($remittance->slip_path);
    }

    public function tds(Request $request): Response
    {
        return Inertia::render('partner/TdsCertificates', [
            'certificates' => TdsCertificate::where('partner_id', $request->user()->partner_id)
                ->with('partner')
                ->latest('id')
                ->paginate(30)
                ->through(fn (TdsCertificate $c) => $c->toListArray()),
            'statuses' => TdsCertificate::STATUSES,
        ]);
    }

    public function storeTds(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2020,2100'],
            'remark' => ['nullable', 'string', 'max:500'],
            'file' => ['required', ...self::FILE_RULES],
        ]);
        TdsCertificate::create([
            ...collect($data)->except('file')->all(),
            'partner_id' => $request->user()->partner_id,
            'path' => $request->file('file')->store('tds/'.tenant('id'), 'local'),
            'created_by' => $request->user()->id,
        ]);

        return back()->with('success', __('Certificate sent to the call center for checking.'));
    }

    public function tdsFile(Request $request, TdsCertificate $certificate): StreamedResponse
    {
        abort_unless($certificate->partner_id === $request->user()->partner_id, 404);

        return Storage::disk('local')->download($certificate->path);
    }
}
