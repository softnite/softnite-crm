<?php

namespace App\Services\Billing;

use App\Models\Central\Tenant;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Renewal of a plan with a "valid till" date: the price of the chosen months is taken from the wallet and "valid till"
 * moves forward, both or none. No bill is made: GST was paid with the wallet recharge.
 */
class PlanRenewal
{
    public function __construct(private WalletRecharge $billing, private Wallet $wallet) {}

    public function fromWallet(Tenant $tenant, int $months): Tenant
    {
        if (! $tenant->package) {
            throw new RuntimeException(__('Your package has no price yet — contact Softnite.'));
        }
        $quote = $this->billing->renewalQuote($tenant, $tenant->package, $months);

        return DB::connection((new Tenant)->getConnectionName())->transaction(function () use ($tenant, $months, $quote) {
            $row = Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            if ((float) $row->wallet_balance < $quote['amount']) {
                throw new RuntimeException(
                    __('The wallet needs ₹:amount more. Please recharge first.', [
                        'amount' => number_format($quote['amount'] - (float) $row->wallet_balance, 2),
                    ]),
                );
            }
            [$from, $to] = WalletRecharge::nextPeriod($row, $months);
            $this->wallet->debit(
                $row,
                $quote['amount'],
                'plan_renewal',
                'plan:'.$from->toDateString(),
                "{$tenant->package->name} plan · {$from->format('d M Y')} – {$to->format('d M Y')}",
            );
            $row->refresh()->update(['expiry_date' => $to]);

            return $row;
        });
    }
}
