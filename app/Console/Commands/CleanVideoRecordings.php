<?php

namespace App\Console\Commands;

use App\Models\Central\Tenant;
use App\Models\VideoCall;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** Every night: delete video call recordings older than crm.video.keep_days (90) for every Admin. */
class CleanVideoRecordings extends Command
{
    protected $signature = 'video:clean';

    protected $description = 'Delete old video call recordings';

    public function handle(): int
    {
        $days = (int) config('crm.video.keep_days');

        Tenant::all()->each(fn (Tenant $tenant) => $tenant->run(function () use ($tenant, $days) {
            $old = VideoCall::whereNotNull('recording_path')->where('created_at', '<', now()->subDays($days))->get();
            foreach ($old as $call) {
                Storage::disk('local')->delete($call->recording_path);
                $call->update(['recording_path' => null]);
            }
            if ($old->isNotEmpty()) {
                $this->info("{$tenant->id}: {$old->count()} recordings deleted");
            }
        }));

        return self::SUCCESS;
    }
}
