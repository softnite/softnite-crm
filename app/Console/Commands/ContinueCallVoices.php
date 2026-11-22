<?php

namespace App\Console\Commands;

use App\Models\CallVoice;
use App\Models\Central\Tenant;
use App\Services\Ai\RecordingVoice;
use Illuminate\Console\Command;
use Throwable;

/** Every minute: recordings being translated go on even when nobody keeps the screen open. */
class ContinueCallVoices extends Command
{
    protected $signature = 'voices:continue';

    protected $description = 'Continue recordings that are being put into another language';

    public function handle(RecordingVoice $recordings): int
    {
        Tenant::where('status', 'active')
            ->get()
            ->filter(fn (Tenant $tenant) => $tenant->isUsable())
            ->each(function (Tenant $tenant) use ($recordings) {
                try {
                    $tenant->run(
                        fn () => CallVoice::where('status', 'working')
                            ->oldest('id')
                            ->limit(20)
                            ->get()
                            ->each(fn (CallVoice $voice) => $recordings->next($voice)),
                    );
                } catch (Throwable $e) {
                    report($e);
                }
            });

        return self::SUCCESS;
    }
}
