<?php

namespace App\Services\Billing;

use App\Models\Attendance;
use App\Models\Central\Tenant;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Agents' monthly fee, paid from the Admin's prepaid wallet (only when the Admin is on wallet billing).
 * Always called with the Admin's database open.
 *
 *   startMonth()     agent added / switched on / month over → one month in advance is taken from the wallet
 *                    (human agent: package price per human agent; AI agent: price per AI agent)
 *   daily()          every night, for yesterday:
 *                      - a HUMAN agent who was absent or on leave on a working day (not Sunday, not a holiday)
 *                        gets that day's money back:  monthly fee ÷ days in that month
 *                      - an agent switched off gets the unused days back
 *                      - agents whose month is over: next month is taken (if the wallet can pay)
 *   Not enough money → the agent is put on hold (cannot log in) until the wallet is recharged (releaseHolds()).
 * Every amount goes through Wallet with its own reference, so nothing is taken or given back twice.
 */
class AgentBilling
{
    public function __construct(private Wallet $wallet) {}

    private function tenant(): Tenant
    {
        return Tenant::with('package')->findOrFail(tenant('id'));
    }

    public static function fee(Tenant $tenant, User $agent): float
    {
        $p = $tenant->package;

        return (float) ($agent->agent_kind === 'ai' ? $p?->price_per_ai_agent ?? 0 : $p?->price_per_agent ?? 0);
    }

    /** Take one month for this agent starting $from (today by default). Returns false when put on hold. */
    public function startMonth(User $agent, ?Carbon $from = null): bool
    {
        $tenant = $this->tenant();
        if (! $tenant->paysFromWallet() || $agent->role !== User::AGENT || ! $agent->is_active) {
            return true;
        }
        $from ??= today();
        $until = $from->copy()->addMonthNoOverflow()->subDay();
        $fee = self::fee($tenant, $agent);

        if ($fee <= 0) {
            $agent->update(['cycle_start' => $from, 'billed_until' => $until, 'monthly_fee' => 0, 'billing_hold' => false]);

            return true;
        }
        if ((float) $tenant->wallet_balance < $fee) {
            $agent->update(['billing_hold' => true]);

            return false;
        }

        $kind = $agent->agent_kind === 'ai' ? 'AI agent' : 'Human agent';
        $this->wallet->debit(
            $tenant,
            $fee,
            'agent_month',
            "agent:{$agent->id}:{$from->toDateString()}",
            "$kind {$agent->name} · {$from->format('d M')} – {$until->format('d M Y')}",
        );
        $agent->update(['cycle_start' => $from, 'billed_until' => $until, 'monthly_fee' => $fee, 'billing_hold' => false]);

        return true;
    }

    /** After a recharge: agents on hold start their month now (as many as the wallet can pay). */
    public function releaseHolds(): int
    {
        $released = 0;
        User::where('role', User::AGENT)
            ->where('is_active', true)
            ->where('billing_hold', true)
            ->orderBy('id')
            ->get()
            ->each(function (User $a) use (&$released) {
                $released += $this->startMonth($a) ? 1 : 0;
            });

        return $released;
    }

    /** The nightly run for one Admin. @return array{refunds: int, renewed: int, held: int} */
    public function daily(?Carbon $today = null): array
    {
        $today ??= today();
        $yesterday = $today->copy()->subDay();
        $done = ['refunds' => 0, 'renewed' => 0, 'held' => 0];
        if (! $this->tenant()->paysFromWallet()) {
            return $done;
        }

        // Agents added before wallet billing was switched on (no paid month yet) start their first month now.
        User::where('role', User::AGENT)
            ->where('is_active', true)
            ->whereNull('billed_until')
            ->where('billing_hold', false)
            ->get()
            ->each(fn (User $a) => $this->startMonth($a, $today) ? $done['renewed']++ : $done['held']++);

        foreach (User::where('role', User::AGENT)->whereNotNull('billed_until')->get() as $agent) {
            // 1. switched off: unused days back (from today to the end of the paid month), once
            if (! $agent->is_active) {
                if ($agent->billed_until->gte($today) && (float) $agent->monthly_fee > 0) {
                    $days = (int) $today->diffInDays($agent->billed_until) + 1;
                    $this->giveBack(
                        $agent,
                        $days,
                        "off:{$agent->id}:{$agent->cycle_start->toDateString()}",
                        "unused $days day(s) after switching off",
                    );
                    $agent->update(['billed_until' => $yesterday]);
                    $done['refunds']++;
                }

                continue;
            }

            // 2. absent / on leave yesterday (human agents, working days only)
            if ($this->wasAwayOnWorkingDay($agent, $yesterday)) {
                $this->giveBack(
                    $agent,
                    1,
                    "absent:{$agent->id}:{$yesterday->toDateString()}",
                    'absent / on leave '.$yesterday->format('d M'),
                );
                $done['refunds']++;
            }

            // 3. month over → next month in advance
            if ($agent->billed_until->lt($today)) {
                $this->startMonth($agent, $today) ? $done['renewed']++ : $done['held']++;
            }
        }
        // agents on hold try again (a recharge may have come in)
        $this->releaseHolds();

        return $done;
    }

    private function wasAwayOnWorkingDay(User $agent, Carbon $day): bool
    {
        if (
            $agent->agent_kind === 'ai' ||
            (float) $agent->monthly_fee <= 0 ||
            $agent->billing_hold ||
            $day->lt($agent->cycle_start) ||
            $day->gt($agent->billed_until)
        ) {
            return false;
        }
        if ($day->isSunday() || Holiday::whereDate('date', $day)->exists()) {
            return false; // paid days anyway
        }
        $present = Attendance::where('user_id', $agent->id)->whereDate('date', $day)->exists();
        $onLeave = LeaveRequest::where('user_id', $agent->id)->approvedBetween($day, $day)->exists();

        return ! $present || $onLeave;
    }

    private function giveBack(User $agent, int $days, string $ref, string $why): void
    {
        $cycleDays = (int) $agent->cycle_start->diffInDays($agent->billed_until) + 1;
        $amount = round(((float) $agent->monthly_fee * $days) / max(1, $cycleDays), 2);
        if ($amount > 0) {
            $this->wallet->creditOnce($this->tenant(), $amount, 'agent_refund', $ref, "{$agent->name} · $why");
        }
    }
}
