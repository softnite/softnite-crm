<?php

namespace App\Services\Billing;

use App\Models\CallLog;
use App\Models\Central\Tenant;

/**
 * Per-minute price for calls, taken from the Admin's wallet once, when the operator says the call is over.
 *   minutes = every started minute of talk time (1 min 5 s = 2 minutes); missed / not-connected calls are free
 *   rate    = Tenant::minuteRate('ai') when the call's agent is an AI agent, otherwise minuteRate('human')
 * The operator cannot be stopped mid-call, so the wallet may go below 0; then "Call Now" is blocked and the
 * Admin sees the low-balance strip until they recharge.
 */
class CallBilling
{
    public function __construct(private Wallet $wallet) {}

    public static function minutes(int $talkSeconds): int
    {
        return $talkSeconds > 0 ? (int) ceil($talkSeconds / 60) : 0;
    }

    public function charge(CallLog $call): void
    {
        $minutes = self::minutes((int) $call->talk_seconds);
        if ($call->is_missed || $minutes === 0 || (float) $call->charged_amount > 0) {
            return;
        }
        $tenant = Tenant::with('package')->findOrFail(tenant('id'));
        $kind = $call->agent?->agent_kind === 'ai' ? 'ai' : 'human';
        $amount = round($minutes * $tenant->minuteRate($kind), 2);
        if ($amount <= 0) {
            return;
        }

        $this->wallet->debit(
            $tenant,
            $amount,
            'call',
            'call:'.$call->id,
            ($call->direction === 'in' ? 'Incoming' : 'Outgoing').
                " call · $minutes min · ".
                ($kind === 'ai' ? 'AI agent' : 'human agent').
                ($call->agent_name ? " · {$call->agent_name}" : ''),
        );
        $call->forceFill(['charged_amount' => $amount])->saveQuietly();
    }

    /** Outgoing calls need at least one minute of money in the wallet (only when a per-minute price is set). */
    public static function canDialOut(): bool
    {
        $tenant = Tenant::with('package')->findOrFail(tenant('id'));
        $rate = $tenant->minuteRate('human');

        return $rate <= 0 || (float) $tenant->wallet_balance >= $rate;
    }
}
