<?php

namespace App\Services\Billing;

use App\Models\Central\Tenant;
use App\Models\VideoCall;

/**
 * Video calls are a paid service, switched on per Admin by the Master Admin.
 *   canStart()        video is on and the wallet has at least one minute of money
 *   minutesUsed()     every started minute counts (1 min 5 s = 2 minutes); only answered calls cost money
 *   stopIfNoBalance() during a call: when the running minute can no longer be paid, the call is ended
 *                     (and only the minutes the balance could pay are charged, so it never goes below 0)
 *   charge()          when the call ends: minutes × rate is taken from the wallet, once per call
 */
class VideoCallBilling
{
    public function __construct(private Wallet $wallet) {}

    public function tenant(): Tenant
    {
        return Tenant::findOrFail(tenant('id'));
    }

    public function isEnabled(): bool
    {
        return (bool) $this->tenant()->video_enabled;
    }

    public function rate(): float
    {
        return (float) $this->tenant()->video_rate_per_minute;
    }

    /** Null when the call may start, otherwise the reason it may not. */
    public function cannotStartReason(): ?string
    {
        $tenant = $this->tenant();
        if (! $tenant->video_enabled) {
            return 'Video calls are not switched on for your account.';
        }
        if ((float) $tenant->wallet_balance < (float) $tenant->video_rate_per_minute) {
            return 'The wallet balance is too low for a video call. Please add money.';
        }

        return null;
    }

    public function minutesUsed(VideoCall $call): int
    {
        $seconds = $call->seconds();

        return $seconds > 0 ? (int) ceil($seconds / 60) : 0;
    }

    /** Ends a live call whose cost has reached the wallet balance. Returns true if it was ended. */
    public function stopIfNoBalance(VideoCall $call): bool
    {
        $rate = $this->rate();
        if ($call->status !== 'active' || $rate <= 0) {
            return false;
        }
        // The minute now running is already counted, so the call stops before the balance goes far below 0.
        if ($this->minutesUsed($call) * $rate <= (float) $this->tenant()->wallet_balance) {
            return false;
        }
        $call->update(['status' => 'ended', 'ended_at' => now(), 'end_reason' => 'wallet']);

        return true;
    }

    /** Take the money for a finished call (safe to call more than once). */
    public function charge(VideoCall $call): void
    {
        $minutes = $this->minutesUsed($call);
        // Stopped because the money ran out: charge only the minutes the balance could pay (never below 0).
        if ($call->end_reason === 'wallet' && $this->rate() > 0) {
            $minutes = min($minutes, (int) floor((float) $this->tenant()->wallet_balance / $this->rate()));
        }
        $amount = round($minutes * $this->rate(), 2);
        if ($amount <= 0 || $call->charged_amount > 0) {
            return;
        }

        $this->wallet->debit(
            $this->tenant(),
            $amount,
            'video_call',
            "video:{$call->id}",
            "Video call {$call->caller?->name} → {$call->callee?->name}, $minutes min",
        );
        $call->forceFill(['charged_minutes' => $minutes, 'charged_amount' => $amount])->saveQuietly();
    }
}
