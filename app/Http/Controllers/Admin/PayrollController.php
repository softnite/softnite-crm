<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ArrayExport;
use App\Http\Controllers\Controller;
use App\Models\Payslip;
use App\Models\User;
use App\Services\Accounts\PayrollDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Agent salaries (the Admin's own agents): salary setup (PF / ESI / PT / TDS, bank), advances, monthly slips,
 * "mark paid", and the bank file (CSV). Agents on Softnite's payroll are not here — the Master Admin pays them.
 * The work itself is in App\Services\Accounts\PayrollDesk (shared with the Master Admin).
 */
class PayrollController extends Controller
{
    private const BY = User::PAYROLL_ADMIN;

    public function __construct(private PayrollDesk $desk) {}

    public function index(Request $request): Response
    {
        $month = $request->input('month', now()->format('Y-m'));

        return Inertia::render(
            'admin/Payroll',
            ['month' => $month, 'base' => '/admin/payroll', 'slipBase' => '/payslips', 'showYear' => true] +
                $this->desk->overview($month, self::BY),
        );
    }

    public function saveProfile(Request $request, int $user): RedirectResponse
    {
        $this->desk->saveProfile(
            $this->desk->agent($user, self::BY),
            $request->validate(PayrollDesk::profileRules(), PayrollDesk::profileMessages()),
        );

        return back()->with('success', __('Saved.'));
    }

    public function addAdvance(Request $request, int $user): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:1'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        $this->desk->addAdvance($this->desk->agent($user, self::BY), $data);

        return back()->with('success', __('Advance saved. It is recovered in the next salary slip.'));
    }

    public function generate(Request $request): RedirectResponse
    {
        $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $count = $this->desk->generate($request->input('month'), self::BY);

        return back()->with('success', __(':count salary slips made.', ['count' => $count]));
    }

    public function saveDeductions(Request $request, int $payslip): RedirectResponse
    {
        $money = ['required', 'numeric', 'min:0', 'max:10000000'];
        $data = $request->validate(['pf' => $money, 'esi' => $money, 'pt' => $money, 'tds' => $money, 'advance' => $money]);
        $this->desk->saveDeductions($this->desk->payslip($payslip, self::BY), $data);

        return back()->with('success', __('Saved.'));
    }

    public function export(Request $request): BinaryFileResponse
    {
        $month = $request->validate(['month' => ['sometimes', 'date_format:Y-m']])['month'] ?? now()->format('Y-m');
        $headings = [
            'Agent name',
            'Agent ID',
            'Grade',
            'Price',
            'Partner',
            'Leave',
            'Holidays / weekly off',
            'Absent',
            'Working days',
            'Gross',
            'ESI',
            'PF',
            'Professional tax',
            'Advance',
            'TDS',
            'Net',
            'Status',
        ];

        return Excel::download(
            new ArrayExport($headings, $this->desk->exportRows($month, self::BY)),
            "attendance-salary-$month.xlsx",
        );
    }

    public function markPaid(Request $request, int $payslip): RedirectResponse
    {
        $this->desk->markPaid($this->desk->payslip($payslip, self::BY), $request->input('payment_ref'));

        return back()->with('success', __('Marked as paid.'));
    }

    /** Printable salary slip (a manager, or the agent for their own slip). */
    public function slip(Request $request, Payslip $payslip): Response
    {
        $user = $request->user();
        abort_unless($user->isManager() || $payslip->user_id === $user->id, 403);

        return Inertia::render('accounts/Payslip', $this->desk->slipProps($payslip, (string) tenant('company_name')));
    }

    public function remittance(Request $request): StreamedResponse
    {
        $month = $request->input('month', now()->format('Y-m'));

        return PayrollDesk::csv($this->desk->remittanceRows($month, self::BY), $month);
    }
}
