<?php

namespace App\Console\Commands;

use App\Models\Central\Tenant;
use App\Services\Leads\IndiaMartPuller;
use Illuminate\Console\Command;

/** Runs every 10 minutes: pulls new IndiaMART leads for every active Admin that saved a CRM key. */
class PullIndiaMartLeads extends Command
{
    protected $signature = 'leads:indiamart';

    protected $description = 'Pull new IndiaMART leads for every Admin';

    public function handle(): int
    {
        Tenant::where('status', 'active')
            ->get()
            ->each(function (Tenant $tenant) {
                $added = $tenant->run(fn () => app(IndiaMartPuller::class)->pull());
                if ($added) {
                    $this->info("{$tenant->id}: $added new IndiaMART leads");
                }
            });

        return self::SUCCESS;
    }
}
