<?php

namespace App\Console\Commands;

use App\Models\Central\Tenant;
use App\Services\Alerts\AgentWatch;
use Illuminate\Console\Command;
use Throwable;

/** Every 2 minutes, for every Admin: call-backs that are due, idle agents, missed calls and missed call-backs. */
class WatchAgents extends Command
{
    protected $signature = 'alerts:watch';

    protected $description = 'Notify agents and partners about due call-backs, idle agents and missed calls';

    public function handle(AgentWatch $watch): int
    {
        Tenant::all()->filter(fn (Tenant $tenant) => $tenant->isUsable())->each(function (Tenant $tenant) use ($watch) {
            try {
                $tenant->run(fn () => $watch->run());
            } catch (Throwable $e) {
                report($e); // the other Admins must still be looked at
            }
        });

        return self::SUCCESS;
    }
}
