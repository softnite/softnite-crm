<?php

namespace App\Console\Commands;

use App\Models\Central\Tenant;
use App\Models\TrainingVideo;
use Illuminate\Console\Command;

/** Every night: training videos older than 90 days (crm.training_videos.keep_days) are deleted, with their files. */
class CleanTrainingVideos extends Command
{
    protected $signature = 'training:clean';

    protected $description = 'Delete old training videos';

    public function handle(): int
    {
        $before = now()->subDays((int) config('crm.training_videos.keep_days'));
        Tenant::all()->each(
            fn (Tenant $tenant) => $tenant->run(fn () => TrainingVideo::where('created_at', '<', $before)->get()->each->delete()),
        );

        return self::SUCCESS;
    }
}
