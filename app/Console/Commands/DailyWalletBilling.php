<?php

namespace App\Console\Commands;

use App\Models\Central\Tenant;
use App\Services\Billing\AgentBilling;
use Illuminate\Console\Command;
use Throwable;

/** Every night, for every Admin on wallet billing: absent-day money back, next months, holds (see AgentBilling). */
class DailyWalletBilling extends Command
{
    protected $signature = 'billing:daily';

    protected $description = 'Agents\' monthly fee from the wallet: refunds for absent days, next months, holds';

    public function handle(AgentBilling $billing): int
    {
        Tenant::where('status', 'active')->get()->each(function (Tenant $tenant) use ($billing) {
            try {
                $done = $tenant->run(fn () => $billing->daily());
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
