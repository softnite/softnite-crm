<?php

namespace App\Services\Billing;

use App\Models\Central\Tenant;
use App\Models\Central\WalletTransaction;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The prepaid wallet of an Admin (kept in the central database, so the Master Admin controls it).
 * Every change goes through credit() or debit(): the tenant row is locked, the balance changes and one
 * wallet_transactions line is written with the balance after it — so the history always adds up.
 */
class Wallet
{
    /** Master Admin adds money (after the Admin paid Softnite). */
    public function credit(
        Tenant $tenant,
        float $amount,
        string $note,
        ?int $by = null,
        string $reason = 'top_up',
    ): WalletTransaction {
        if ($amount <= 0) {
            throw new RuntimeException('Amount must be more than 0.');
        }

        return $this->change($tenant, 'credit', $amount, $reason, null, $note, $by);
    }

    /** Money added by an online payment: once per payment reference (e.g. the Razorpay order id). */
    public function creditOnce(Tenant $tenant, float $amount, string $reason, string $ref, string $note): WalletTransaction
    {
        return $this->change($tenant, 'credit', $amount, $reason, $ref, $note, null);
    }

    /**
     * Take money for usage. $ref makes it happen once only (e.g. "video:15"): a second call with the same
     * $ref returns the first transaction instead of charging again. The balance may go a little below 0
     * when a call ran past the last rupee — the next top-up covers it.
     */
    public function debit(Tenant $tenant, float $amount, string $reason, string $ref, string $note): WalletTransaction
    {
        return $this->change($tenant, 'debit', $amount, $reason, $ref, $note, null);
    }

    /** Master Admin corrects a mistake: positive adds, negative takes away. */
    public function adjust(Tenant $tenant, float $amount, string $note, int $by): WalletTransaction
    {
        return $amount >= 0
            ? $this->credit($tenant, $amount, $note, $by, 'adjustment')
            : $this->change($tenant, 'debit', -$amount, 'adjustment', null, $note, $by);
    }

    public function balance(Tenant $tenant): float
    {
        return (float) Tenant::whereKey($tenant->id)->value('wallet_balance');
    }

    private function change(
        Tenant $tenant,
        string $type,
        float $amount,
        string $reason,
        ?string $ref,
        string $note,
        ?int $by,
    ): WalletTransaction {
        $amount = round($amount, 2);

        return DB::connection((new Tenant)->getConnectionName())->transaction(function () use (
            $tenant,
            $type,
            $amount,
            $reason,
            $ref,
            $note,
            $by,
        ) {
            $row = Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            // Looked up while the wallet is locked, so two calls at the same moment cannot both pass.
            $already =
                $ref === null
                    ? null
                    : WalletTransaction::where(['tenant_id' => $tenant->id, 'reason' => $reason, 'ref' => $ref])->first();
            if ($already) {
                return $already;
            }
            $balance = round((float) $row->wallet_balance + ($type === 'credit' ? $amount : -$amount), 2);
            Tenant::whereKey($tenant->id)->update(['wallet_balance' => $balance]);
            $tenant->setAttribute('wallet_balance', $balance);

            return WalletTransaction::create([
                'tenant_id' => $tenant->id,
                'type' => $type,
                'amount' => $amount,
                'balance_after' => $balance,
                'reason' => $reason,
                'ref' => $ref,
                'note' => mb_substr($note, 0, 255),
                'created_by' => $by,
            ]);
        });
    }
}
