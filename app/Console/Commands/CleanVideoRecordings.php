<?php

namespace App\Console\Commands;

use App\Models\Central\Tenant;
use App\Models\VideoCall;
use App\Services\Video\RecordingStore;
use Illuminate\Console\Command;
use Throwable;

/**
 * Every 5 minutes, for every Admin:
 *   1. a call left "active" for 4 hours (someone closed the browser) is marked ended,
 *   2. finished recordings are moved from this server to Cloudflare R2,
 *   3. recordings older than crm.video.keep_days (15) are deleted.
 */
class CleanVideoRecordings extends Command
{
    protected $signature = 'video:clean';

    protected $description = 'Move finished video call recordings to R2 and delete old ones';

    public function handle(RecordingStore $store): int
    {
        $days = (int) config('crm.video.keep_days');

        Tenant::all()->each(
            fn (Tenant $tenant) => $tenant->run(function () use ($tenant, $store, $days) {
                VideoCall::where('status', 'active')
                    ->where('answered_at', '<', now()->subHours(4))
                    ->update(['status' => 'ended', 'ended_at' => now()]);

                $moved = 0;
                $finished = VideoCall::whereNotNull('recording_path')
                    ->where('recording_disk', 'local')
                    ->whereNotIn('status', ['ringing', 'active'])
                    ->where('ended_at', '<', now()->subSeconds(RecordingStore::SETTLE_SECONDS))
                    ->get();
                foreach ($finished as $call) {
                    try {
                        $moved += $store->moveToCloud($call) ? 1 : 0;
                    } catch (Throwable $e) {
                        report($e); // try again next time
                    }
                }

                $old = VideoCall::whereNotNull('recording_path')
                    ->where('created_at', '<', now()->subDays($days))
                    ->get();
                foreach ($old as $call) {
                    $store->delete($call);
                }

                if ($moved || $old->isNotEmpty()) {
                    $this->info("{$tenant->id}: $moved moved to R2, {$old->count()} old recordings deleted");
                }
            }),
        );

        return self::SUCCESS;
    }
}
