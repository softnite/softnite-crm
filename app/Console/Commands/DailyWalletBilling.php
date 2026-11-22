<?php

namespace App\Console\Commands;

use App\Models\Central\Tenant;
use App\Services\Billing\AgentBilling;
use App\Services\Billing\NumberFees;
use App\Services\Billing\YearlyMaintenance;
use Illuminate\Console\Command;
use Throwable;

/**
 * Every night, for every Admin: absent-day money back, agents' next months, holds, extra numbers;
 * and the yearly maintenance bill.
 */
class DailyWalletBilling extends Command
{
    protected $signature = 'billing:daily';

    protected $description = 'Agents\' monthly fee from the wallet: refunds for absent days, next months, holds';

    public function handle(AgentBilling $billing, NumberFees $numberFees, YearlyMaintenance $maintenance): int
    {
        Tenant::where('status', 'active')
            ->get()
            ->each(function (Tenant $tenant) use ($billing, $numberFees, $maintenance) {
                try {
                    $maintenance->daily($tenant);
                    if ($tenant->isExpired()) {
                        return; // services are stopped: nothing more is taken from the wallet
                    }
                    $done = $tenant->run(fn () => $billing->daily());
                    $done['numbers'] = $numberFees->chargeMonth($tenant);
                    if (array_sum($done)) {
                        $this->info("{$tenant->id}: ".json_encode($done));
                    }
                } catch (Throwable $e) {
                    report($e);
                    $this->error("{$tenant->id}: {$e->getMessage()}");
                }
            });

        return self::SUCCESS;
    }
}
