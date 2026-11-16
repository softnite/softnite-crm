<?php

namespace App\Console\Commands;

use App\Services\Billing\SoftniteZoho;
use Illuminate\Console\Command;

/** Every 10 minutes: Softnite's GST bills (recharge / renewal) that are not in Zoho Books yet are sent there. */
class SyncZohoBills extends Command
{
    protected $signature = 'billing:zoho';

    protected $description = 'Send Softnite\'s GST bills to Softnite\'s Zoho Books';

    public function handle(SoftniteZoho $zoho): int
    {
        if (! SoftniteZoho::configured()) {
            return self::SUCCESS;
        }
        [$counts, $errors] = $zoho->syncPending();
        if (array_sum($counts)) {
            $this->info(json_encode($counts));
        }
        foreach ($errors as $e) {
            $this->warn($e);
        }

        return self::SUCCESS;
    }
}
