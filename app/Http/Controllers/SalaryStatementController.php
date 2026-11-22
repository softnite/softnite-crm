<?php

namespace App\Http\Controllers;

use App\Models\Payslip;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Yearly salary statement for one agent (Indian financial year, April → March):
 * month-wise gross, PF, ESI, PT, TDS, advance and net, with totals. Useful for TDS / Form 16 work and
 * for the agent's loan papers. The official Form 16 still comes from the TRACES site; this is the summary.
 *   agent   → own statement only
 *   manager → any agent
 */
class SalaryStatementController extends Controller
{
    public function show(Request $request, User $user, ?int $year = null): Response
    {
        $me = $request->user();
        abort_unless($me->isManager() || $me->id === $user->id, 403);

        // Financial year that starts in April of $year (default: the current one).
        $year ??= now()->month >= 4 ? now()->year : now()->year - 1;
        $months = collect(range(0, 11))->map(fn ($i) => now()->setDate($year, 4, 1)->addMonths($i)->format('Y-m'));

        $slips = Payslip::where('user_id', $user->id)->whereIn('month', $months)->orderBy('month')->get();
        $sum = fn (string $field) => round((float) $slips->sum($field), 2);

        return Inertia::render('accounts/SalaryStatement', [
            'agent' => [
                'id' => $user->id,
                'name' => $user->name,
                'code' => $user->agent_code,
                'pan' => $user->salaryProfile?->pan,
            ],
            'company' => tenant('company_name'),
            'year' => $year,
            'rows' => $slips->map(
                fn (Payslip $s) => $s->only([
                    'month',
                    'payable_days',
                    'gross',
                    'pf',
                    'esi',
                    'pt',
                    'tds',
                    'advance',
                    'net',
                    'status',
                ]),
            ),
            'totals' => collect(['gross', 'pf', 'esi', 'pt', 'tds', 'advance', 'net'])->mapWithKeys(fn ($f) => [$f => $sum($f)]),
            'years' => range(now()->year - 3, now()->month >= 4 ? now()->year : now()->year - 1),
            'back' => $me->isAgent() ? '/agent/salary' : '/admin/payroll',
        ]);
    }
}
