<?php

namespace App\Console\Commands;

use App\Models\AiCallReview;
use App\Models\CallLog;
use App\Models\Central\Tenant;
use App\Models\Setting;
use App\Services\Ai\CallScorer;
use App\Services\Ai\SpeechToText;
use Illuminate\Console\Command;
use Throwable;

/**
 * Every 15 minutes: for each Admin that switched AI scoring on (Settings → AI), take up to 20 new recorded
 * calls (talk time at least 20 seconds), make a transcript, and let Claude score it.
 */
class AiScoreCalls extends Command
{
    protected $signature = 'calls:ai-score {--limit=20}';

    protected $description = 'AI transcript + quality score for new recorded calls';

    public function handle(SpeechToText $stt, CallScorer $scorer): int
    {
        Tenant::where('status', 'active')
            ->get()
            ->filter(fn (Tenant $tenant) => $tenant->isUsable())
            ->each(function (Tenant $tenant) use ($stt, $scorer) {
                $tenant->run(function () use ($tenant, $stt, $scorer) {
                    if (! Setting::get('ai_scoring_enabled')) {
                        return;
                    }
                    $calls = CallLog::with('lead.campaign.scripts')
                        ->whereNotNull('recording_url')
                        ->where('talk_seconds', '>=', 20)
                        ->whereDoesntHave('aiReview')
                        ->latest('id')
                        ->limit((int) $this->option('limit'))
                        ->get();

                    foreach ($calls as $call) {
                        $review = AiCallReview::create(['call_log_id' => $call->id, 'status' => 'pending']);
                        try {
                            $text = $stt->transcribe((string) $call->safeRecordingUrl());
                            if (mb_strlen(trim($text['text'])) < 20) {
                                $review->update([
                                    'status' => 'skipped',
                                    'transcript' => $text['text'],
                                    'error' => 'Too little speech to score.',
                                ]);

                                continue;
                            }
                            $script = $call->lead?->campaign?->scripts->first()?->script;
                            $result = $scorer->score($text['text'], $script);
                            $review->update(
                                ['status' => 'done', 'transcript' => $text['text'], 'language' => $text['language']] + $result,
                            );
                        } catch (Throwable $e) {
                            $review->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 250)]);
                        }
                    }
                    if ($calls->isNotEmpty()) {
                        $this->info("{$tenant->id}: {$calls->count()} calls reviewed");
                    }
                });
            });

        return self::SUCCESS;
    }
}
