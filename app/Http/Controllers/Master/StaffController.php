<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Central\MasterAuditLog;
use App\Models\Central\Tenant;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\Accounts\PayrollDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Master Admin → Softnite staff: agents who work inside an Admin's account but are on SOFTNITE's payroll.
 *   agents()   every agent of every Admin, with "Payroll by: Softnite / Admin" to choose
 *   leaves()   leave requests of Softnite-payroll agents (from all Admins) — approve / reject here
 *   payroll()  their salary setup, advances, slips, mark paid, bank file — one Admin account at a time
 * Agents live in each Admin's own database, so every action opens that database ($tenant->run).
 */
class StaffController extends Controller
{
    private const BY = User::PAYROLL_SOFTNITE;

    public function __construct(private PayrollDesk $desk) {}

    public function agents(): Response
    {
        $admins = Tenant::orderBy('company_name')->get()->map(
            fn (Tenant $t) => [
                'id' => $t->id,
                'company_name' => $t->company_name,
                'agents' => $t->run(
                    fn () => User::where('role', User::AGENT)
                        ->where('agent_kind', '!=', 'ai')
                        ->orderBy('name')
                        ->get(['id', 'name', 'agent_code', 'is_active', 'payroll_by'])
                        ->toArray(),
                ),
                'pending_leave' => $t->run(fn () => LeaveRequest::where('status', 'pending')->payrollBy(self::BY)->count()),
            ],
        );

        return Inertia::render('master/StaffAgents', ['admins' => $admins]);
    }

    public function setPayroll(Request $request, Tenant $tenant, int $user): RedirectResponse
    {
        $data = $request->validate(['payroll_by' => ['required', Rule::in([User::PAYROLL_ADMIN, User::PAYROLL_SOFTNITE])]]);
        $name = $tenant->run(function () use ($user, $data) {
            $agent = User::where('role', User::AGENT)->findOrFail($user);
            $agent->update(['payroll_by' => $data['payroll_by']]);

            return $agent->name;
        });
        MasterAuditLog::record('payroll_by', $tenant->id, "$name → {$data['payroll_by']}");

        return back()->with('success', __('Saved.'));
    }

    public function leaves(Request $request): Response
    {
        $status = $request->input('status', 'pending');
        $rows = Tenant::orderBy('company_name')
            ->get()
            ->flatMap(
                fn (Tenant $t) => $t->run(
                    fn () => LeaveRequest::with('user:id,name')
                        ->payrollBy(self::BY)
                        ->when($status !== 'all', fn ($q) => $q->where('status', $status))
                        ->latest('id')
                        ->limit(100)
                        ->get()
                        ->map(fn (LeaveRequest $l) => $l->toListArray() + ['tenant_id' => $t->id, 'admin' => $t->company_name])
                        ->all(),
                ),
            )
            ->sortByDesc('created_at')
            ->values();

        return Inertia::render('master/StaffLeaves', ['leaves' => $rows, 'kinds' => LeaveRequest::KINDS, 'status' => $status]);
    }

    public function decideLeave(Request $request, Tenant $tenant, int $leave): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected'])],
            'note' => ['nullable', 'string', 'max:300'],
        ]);
        $by = $request->user()->name.' (Softnite)';
        $tenant->run(function () use ($leave, $data, $by) {
            $row = LeaveRequest::payrollBy(self::BY)
                ->whereIn('status', ['pending', 'approved'])
                ->findOrFail($leave);
            $row->update([...$data, 'decided_by' => null, 'decided_by_name' => $by, 'decided_at' => now()]);
        });
        MasterAuditLog::record('leave_'.$data['status'], $tenant->id, "Leave #$leave");

        return back()->with('success', $data['status'] === 'approved' ? __('Leave approved.') : __('Leave rejected.'));
    }

    public function payroll(Request $request, Tenant $tenant): Response
    {
        $month = $request->input('month', now()->format('Y-m'));
        $base = "/master/staff/{$tenant->id}/payroll";

        return Inertia::render(
            'admin/Payroll',
            [
                'month' => $month,
                'base' => $base,
                'slipBase' => "$base/slips",
                'showYear' => false,
                'heading' => __('Softnite payroll · :name', ['name' => $tenant->company_name]),
            ] + $tenant->run(fn () => $this->desk->overview($month, self::BY)),
        );
    }

    public function saveProfile(Request $request, Tenant $tenant, int $user): RedirectResponse
    {
        $data = $request->validate(PayrollDesk::profileRules(), PayrollDesk::profileMessages());
        $tenant->run(fn () => $this->desk->saveProfile($this->desk->agent($user, self::BY), $data));

        return back()->with('success', __('Saved.'));
    }

    public function addAdvance(Request $request, Tenant $tenant, int $user): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:1'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        $tenant->run(fn () => $this->desk->addAdvance($this->desk->agent($user, self::BY), $data));

        return back()->with('success', __('Advance saved. It is recovered in the next salary slip.'));
    }

    public function generate(Request $request, Tenant $tenant): RedirectResponse
    {
        $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $count = $tenant->run(fn () => $this->desk->generate($request->input('month'), self::BY));
        MasterAuditLog::record('payroll_generated', $tenant->id, $request->input('month')." · $count slips");

        return back()->with('success', __(':count salary slips made.', ['count' => $count]));
    }

    public function markPaid(Request $request, Tenant $tenant, int $payslip): RedirectResponse
    {
        $tenant->run(fn () => $this->desk->markPaid($this->desk->payslip($payslip, self::BY), $request->input('payment_ref')));

        return back()->with('success', __('Marked as paid.'));
    }

    public function slip(Tenant $tenant, int $payslip): Response
    {
        return Inertia::render(
            'accounts/Payslip',
            $tenant->run(fn () => $this->desk->slipProps($this->desk->payslip($payslip, self::BY), 'Softnite')),
        );
    }

    public function remittance(Request $request, Tenant $tenant): StreamedResponse
    {
        $month = $request->input('month', now()->format('Y-m'));

        return PayrollDesk::csv($tenant->run(fn () => $this->desk->remittanceRows($month, self::BY)), $month);
    }
}
