<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Advance;
use App\Models\Payslip;
use App\Models\SalaryProfile;
use App\Models\User;
use App\Services\Accounts\PayrollCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Agent salaries: salary profile (PF / ESI / PT / TDS, bank), advances, monthly salary slips,
 * "mark paid", and the bank remittance file (CSV) to upload in net banking.
 */
class PayrollController extends Controller
{
    public function index(Request $request): Response
    {
        $month = $request->input('month', now()->format('Y-m'));

        return Inertia::render('admin/Payroll', [
            'month' => $month,
            'agents' => User::where('role', User::AGENT)->orderBy('name')->with('salaryProfile')->get()->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'agent_code' => $u->agent_code,
                'is_active' => $u->is_active,
                'profile' => $u->salaryProfile ? [...$u->salaryProfile->toArray(), 'account_masked' => $u->salaryProfile->maskedAccount()] : null,
                'open_advance' => (float) Advance::where('user_id', $u->id)->whereNull('payslip_id')->sum('amount'),
            ]),
            'payslips' => Payslip::with('user:id,name,agent_code')->where('month', $month)->orderBy('user_id')->get(),
        ]);
    }

    public function saveProfile(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === User::AGENT, 404);
        $data = $request->validate([
            'monthly_salary' => ['required', 'numeric', 'min:0'],
            'pf' => ['boolean'], 'esi' => ['boolean'], 'pt' => ['boolean'],
            'tds_percent' => ['required', 'numeric', 'min:0', 'max:30'],
            'pan' => ['nullable', 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/'],
            'bank_name' => ['nullable', 'string', 'max:80'],
            'account_number' => ['nullable', 'digits_between:6,20'],
            'ifsc' => ['nullable', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
        ], ['pan.regex' => __('PAN looks wrong (e.g. ABCDE1234F).'), 'ifsc.regex' => __('IFSC looks wrong (e.g. HDFC0001234).')]);
        if (empty($data['account_number'])) {
            unset($data['account_number']); // keep the saved one
        }
        SalaryProfile::updateOrCreate(['user_id' => $user->id], $data);

        return back()->with('success', __('Saved.'));
    }

    public function addAdvance(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:1'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        Advance::create($data + ['user_id' => $user->id]);

        return back()->with('success', __('Advance saved. It is recovered in the next salary slip.'));
    }

    public function generate(Request $request, PayrollCalculator $calculator): RedirectResponse
    {
        $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $count = $calculator->generate(Carbon::parse($request->input('month').'-01'));

        return back()->with('success', __(':count salary slips made.', ['count' => $count]));
    }

    public function markPaid(Request $request, Payslip $payslip): RedirectResponse
    {
        $payslip->update(['status' => 'paid', 'paid_at' => now(), 'payment_ref' => $request->input('payment_ref')]);

        return back()->with('success', __('Marked as paid.'));
    }

    /** Printable salary slip (Admin, or the agent for their own slip). */
    public function slip(Request $request, Payslip $payslip): Response
    {
        $user = $request->user();
        abort_unless($user->isManager() || $payslip->user_id === $user->id, 403);
        $payslip->load('user.salaryProfile');

        return Inertia::render('accounts/Payslip', [
            'slip' => $payslip,
            'deductions' => $payslip->deductions(),
            'account' => $payslip->user->salaryProfile?->maskedAccount(),
            'company' => tenant('company_name'),
        ]);
    }

    /** Bank upload file: one row per unpaid slip of the month with a bank account. */
    public function remittance(Request $request): StreamedResponse
    {
        $month = $request->input('month', now()->format('Y-m'));
        $slips = Payslip::with('user.salaryProfile')->where('month', $month)->where('status', 'draft')->where('net', '>', 0)->get();

        return response()->streamDownload(function () use ($slips, $month) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Beneficiary name', 'Account number', 'IFSC', 'Amount', 'Narration']);
            foreach ($slips as $s) {
                $p = $s->user->salaryProfile;
                if ($p?->account_number && $p->ifsc) {
                    fputcsv($out, [$s->user->name, $p->account_number, $p->ifsc, number_format((float) $s->net, 2, '.', ''), "Salary $month"]);
                }
            }
            fclose($out);
        }, "salary-$month.csv", ['Content-Type' => 'text/csv']);
    }
}
