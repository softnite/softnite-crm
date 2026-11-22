<?php

namespace App\Services\Billing;

use App\Models\Central\MasterAuditLog;
use App\Models\Central\Tenant;
use App\Models\User;

/**
 * How an Admin pays Softnite:
 *   wallet   agents' months and extra numbers are taken from the prepaid wallet
 *   invoice  a renewal bill with a "valid till" date (call minutes and video still from the wallet)
 */
class BillingMode
{
    public const WALLET = 'wallet';

    public const INVOICE = 'invoice';

    public function set(Tenant $tenant, string $mode): void
    {
        if ($tenant->billing_mode === $mode) {
            return;
        }
        $tenant->update(['billing_mode' => $mode]);
        if ($mode === self::INVOICE) {
            // Nobody waits for a wallet recharge any more.
            $tenant->run(fn () => User::where('billing_hold', true)->update(['billing_hold' => false]));
        }
        MasterAuditLog::record('billing_mode', $tenant->id, $mode);
    }
}
