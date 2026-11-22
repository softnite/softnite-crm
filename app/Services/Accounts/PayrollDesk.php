<?php

namespace App\Services\Accounts;

use App\Models\Advance;
use App\Models\Payslip;
use App\Models\SalaryProfile;
use App\Models\User;
use App\Services\Reports\AttendanceReport;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The payroll screen's work, shared by the Admin (its own agents) and the Master Admin (agents on Softnite's
 * payroll). Always called with the Admin's database open. $by = User::PAYROLL_ADMIN or User::PAYROLL_SOFTNITE.
 */
class PayrollDesk
{
    public function __construct(private PayrollCalculator $calculator) {}

    /** Validation rules for an agent's salary setup. */
    public static function profileRules(): array
    {
        return [
            'monthly_salary' => ['required', 'numeric', 'min:0'],
            'pf' => ['boolean'],
            'esi' => ['boolean'],
            'pt' => ['boolean'],
            'tds_percent' => ['required', 'numeric', 'min:0', 'max:30'],
            'pan' => ['nullable', 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/'],
            'bank_name' => ['nullable', 'string', 'max:80'],
            'account_number' => ['nullable', 'digits_between:6,20'],
            'ifsc' => ['nullable', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
        ];
    }

    public static function profileMessages(): array
    {
        return [
            'pan.regex' => __('PAN looks wrong (e.g. ABCDE1234F).'),
            'ifsc.regex' => __('IFSC looks wrong (e.g. HDFC0001234).'),
        ];
    }

    /** Agents with salary setup + the month's slips, for one employer. */
    public function overview(string $month, string $by): array
    {
        return [
            'agents' => User::where('role', User::AGENT)
                ->where('payroll_by', $by)
                ->orderBy('name')
                ->with('salaryProfile')
                ->get()
                ->map(
                    fn (User $u) => [
                        'id' => $u->id,
                        'name' => $u->name,
                        'agent_code' => $u->agent_code,
                        'is_active' => $u->is_active,
                        'profile' => $u->salaryProfile
                            ? [...$u->salaryProfile->toArray(), 'account_masked' => $u->salaryProfile->maskedAccount()]
                            : null,
                        'open_advance' => (float) Advance::where('user_id', $u->id)->whereNull('payslip_id')->sum('amount'),
                    ],
                )
                ->all(),
            'payslips' => Payslip::with('user:id,name,agent_code')
                ->where('month', $month)
                ->whereHas('user', fn ($q) => $q->where('payroll_by', $by))
                ->orderBy('user_id')
                ->get()
                ->toArray(),
        ];
    }

    /** The agent must belong to this employer, otherwise 404. */
    public function agent(int $id, string $by): User
    {
        return User::where('role', User::AGENT)->where('payroll_by', $by)->findOrFail($id);
    }

    public function saveProfile(User $agent, array $data): void
    {
        if (empty($data['account_number'])) {
            unset($data['account_number']); // keep the saved one
        }
        SalaryProfile::updateOrCreate(['user_id' => $agent->id], $data);
    }

    public function addAdvance(User $agent, array $data): void
    {
        Advance::create($data + ['user_id' => $agent->id]);
    }

    public function generate(string $month, string $by): int
    {
        return $this->calculator->generate(Carbon::parse($month.'-01'), $by);
    }

    public function payslip(int $id, string $by): Payslip
    {
        return Payslip::whereHas('user', fn ($q) => $q->where('payroll_by', $by))->findOrFail($id);
    }

    /** Deductions typed by the Admin; net = gross minus all of them. @param array{pf: mixed, esi: mixed, pt: mixed, tds: mixed, advance: mixed} $data */
    public function saveDeductions(Payslip $slip, array $data): void
    {
        abort_if($slip->status === 'paid', 422, 'A paid slip cannot be changed.');
        $slip->fill($data + ['is_manual' => true]);
        $slip->net = round((float) $slip->gross - $slip->deductions(), 2);
        $slip->save();
    }

    public function markPaid(Payslip $slip, ?string $ref): void
    {
        $slip->update(['status' => 'paid', 'paid_at' => now(), 'payment_ref' => $ref]);
    }

    /** Attendance and salary of the month, one row per agent, for Excel. */
    public function exportRows(string $month, string $by): array
    {
        $attendance = collect(app(AttendanceReport::class)->forMonth(Carbon::parse($month.'-01'))['rows'])->keyBy('user_id');
        $slips = Payslip::where('month', $month)->get()->keyBy('user_id');

        return User::where('role', User::AGENT)
            ->where('payroll_by', $by)
            ->with('agentService', 'partner')
            ->orderBy('name')
            ->get()
            ->map(function (User $agent) use ($attendance, $slips) {
                $days = $attendance[$agent->id] ?? null;
                $slip = $slips[$agent->id] ?? null;

                return [
                    $agent->name,
                    $agent->agent_code,
                    $agent->agentService?->grade,
                    $agent->agentService?->price,
                    $agent->partner?->name,
                    $days['leave'] ?? 0,
                    $days['off'] ?? 0,
                    $days['absent'] ?? 0,
                    $days['working_days'] ?? 0,
                    $slip?->gross,
                    $slip?->esi,
                    $slip?->pf,
                    $slip?->pt,
                    $slip?->advance,
                    $slip?->tds,
                    $slip?->net,
                    $slip?->status,
                ];
            })
            ->all();
    }

    /** Bank upload file rows: unpaid slips of the month that have a bank account. */
    public function remittanceRows(string $month, string $by): array
    {
        return Payslip::with('user.salaryProfile')
            ->where('month', $month)
            ->where('status', 'draft')
            ->where('net', '>', 0)
            ->whereHas('user', fn ($q) => $q->where('payroll_by', $by))
            ->get()
            ->filter(fn (Payslip $s) => $s->user->salaryProfile?->account_number && $s->user->salaryProfile->ifsc)
            ->map(
                fn (Payslip $s) => [
                    $s->user->name,
                    $s->user->salaryProfile->account_number,
                    $s->user->salaryProfile->ifsc,
                    number_format((float) $s->net, 2, '.', ''),
                    "Salary $month",
                ],
            )
            ->values()
            ->all();
    }

    /** Printable slip props. */
    public function slipProps(Payslip $slip, string $company): array
    {
        $slip->load('user.salaryProfile');

        return [
            'slip' => $slip->toArray(),
            'deductions' => $slip->deductions(),
            'account' => $slip->user->salaryProfile?->maskedAccount(),
            'company' => $company,
        ];
    }

    /** CSV download of remittance rows. */
    public static function csv(array $rows, string $month): StreamedResponse
    {
        return response()->streamDownload(
            function () use ($rows) {
                $out = fopen('php://output', 'w');
                fputcsv($out, ['Beneficiary name', 'Account number', 'IFSC', 'Amount', 'Narration']);
                foreach ($rows as $row) {
                    fputcsv($out, $row);
                }
                fclose($out);
            },
            "salary-$month.csv",
            ['Content-Type' => 'text/csv'],
        );
    }
}
