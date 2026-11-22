<?php

namespace App\Services\Accounts;

use App\Models\Advance;
use App\Models\Payslip;
use App\Models\Setting;
use App\Models\User;
use App\Services\Reports\AttendanceReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Makes salary slips from attendance.
 *
 *   payable days  = days in month − absent days (weekly off and holidays are paid)
 *   earned gross  = monthly salary × payable days ÷ days in month
 *   PF            = 12% of min(basic, 15,000), basic = 50% of earned gross       (if PF is on)
 *   ESI           = 0.75% of earned gross, only if monthly salary ≤ 21,000        (if ESI is on)
 *   PT            = flat amount from Settings when earned gross ≥ the limit        (if PT is on)
 *   TDS           = agent's TDS % of earned gross
 *   advance       = all advances not yet recovered
 *   net           = gross − all of the above
 * Rules and amounts: config/crm.php → payroll (PT can be changed in Settings).
 * A paid slip, or one whose deductions were typed by hand, is never recalculated.
 */
class PayrollCalculator
{
    public function __construct(private AttendanceReport $attendance) {}

    /**
     * @param  string  $payrollBy  'admin' (the Admin's agents) or 'softnite' (agents on Softnite's payroll, run by the Master Admin)
     * @return int how many slips were made / refreshed
     */
    public function generate(Carbon $month, string $payrollBy = User::PAYROLL_ADMIN): int
    {
        $report = $this->attendance->forMonth($month);
        $absent = collect($report['rows'])->keyBy('user_id');
        $key = $month->format('Y-m');
        $count = 0;

        User::where('role', User::AGENT)
            ->where('is_active', true)
            ->where('payroll_by', $payrollBy)
            ->with('salaryProfile')
            ->get()
            ->each(function (User $agent) use ($month, $key, $absent, &$count) {
                $profile = $agent->salaryProfile;
                if (! $profile || (float) $profile->monthly_salary <= 0) {
                    return;
                }
                $existing = Payslip::where('user_id', $agent->id)->where('month', $key)->first();
                if ($existing && ($existing->status === 'paid' || $existing->is_manual)) {
                    return;
                }
                DB::transaction(fn () => $this->makeSlip($agent, $month, (int) ($absent[$agent->id]['absent'] ?? 0)));
                $count++;
            });

        return $count;
    }

    public function makeSlip(User $agent, Carbon $month, int $absentDays): Payslip
    {
        $rules = config('crm.payroll');
        $profile = $agent->salaryProfile;
        $days = $month->daysInMonth;
        $payable = max(0, $days - $absentDays);
        $salary = (float) $profile->monthly_salary;
        $gross = round(($salary * $payable) / $days, 2);

        $pf = $profile->pf
            ? round((min(($gross * $rules['basic_percent']) / 100, $rules['pf_wage_cap']) * $rules['pf_percent']) / 100)
            : 0;
        $esi = $profile->esi && $salary <= $rules['esi_limit'] ? round(($gross * $rules['esi_percent']) / 100) : 0;
        $ptAmount = (float) Setting::get('pt_amount', $rules['pt_amount']);
        $pt = $profile->pt && $gross >= (float) Setting::get('pt_from', $rules['pt_from']) ? $ptAmount : 0;
        $tds = round(($gross * (float) $profile->tds_percent) / 100);

        $slip = Payslip::updateOrCreate(
            ['user_id' => $agent->id, 'month' => $month->format('Y-m')],
            [
                'days_in_month' => $days,
                'absent_days' => $absentDays,
                'payable_days' => $payable,
                'monthly_salary' => $salary,
                'gross' => $gross,
                'pf' => $pf,
                'esi' => $esi,
                'pt' => $pt,
                'tds' => $tds,
                'advance' => 0,
                'net' => 0,
                'status' => 'draft',
            ],
        );

        // Advances: release any earlier link to this slip, then take all unrecovered ones.
        Advance::where('payslip_id', $slip->id)->update(['payslip_id' => null]);
        $advances = Advance::where('user_id', $agent->id)->whereNull('payslip_id')->get();
        Advance::whereIn('id', $advances->pluck('id'))->update(['payslip_id' => $slip->id]);

        $slip->advance = round((float) $advances->sum('amount'), 2);
        $slip->net = round($gross - $pf - $esi - $pt - $tds - $slip->advance, 2);
        $slip->save();

        return $slip;
    }
}
