<?php

namespace App\Services\Ai;

use App\Models\CallLog;
use App\Models\CallTranscript;
use App\Models\CallVoice;
use App\Models\Central\Tenant;
use App\Services\Billing\ServicePrices;
use App\Services\Billing\Wallet;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Makes a call recording readable and audible in another language. Nothing waits for a queue worker: every call of
 * next() does one step, asked by the open screen every few seconds and by voices:continue every minute.
 *
 *   1. send the recording to be written down     2. fetch the text
 *   3. translate it                              4. read it aloud (if the language has a voice)
 * Each language of a call is paid from the Admin's wallet once, when it is ready.
 */
class RecordingVoice
{
    public function __construct(private Sarvam $sarvam, private Wallet $wallet) {}

    /** ₹ for one language of this call: every started minute at the Admin's price. */
    public function price(CallLog $call): float
    {
        $seconds = $call->talk_seconds ?: $call->total_seconds;
        $minutes = max(1, (int) ceil($seconds / 60));

        return round($minutes * ServicePrices::of($this->tenant(), ServicePrices::RECORDING), 2);
    }

    /** Starts it, or gives what is already there; a failed one starts again. */
    public function ask(CallLog $call, string $language): CallVoice
    {
        $ready = CallVoice::where('call_log_id', $call->id)->where('language', $language)->where('status', 'done')->first();
        if ($ready) {
            return $ready; // paid already
        }
        if ((float) $this->tenant()->wallet_balance < $this->price($call)) {
            throw new DomainException('The wallet balance is too low. Please ask your Admin to recharge.');
        }
        $voice = CallVoice::firstOrCreate(['call_log_id' => $call->id, 'language' => $language], ['status' => 'working']);
        if ($voice->status === 'failed') {
            $voice->update(['status' => 'working', 'error' => null]);
            CallTranscript::where('call_log_id', $call->id)->where('status', 'failed')->delete();
        }

        return $voice;
    }

    /** One step. Two people asking at the same time do not do the same step twice. */
    public function next(CallVoice $voice): CallVoice
    {
        if ($voice->status !== 'working') {
            return $voice;
        }
        $lock = Cache::lock('call-voice:'.tenant('id').":{$voice->call_log_id}", 180);
        if (! $lock->get()) {
            return $voice;
        }
        try {
            $this->step($voice->refresh());
        } catch (Throwable $e) {
            report_if(! $e instanceof RuntimeException, $e);
            $voice->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 250)]);
        } finally {
            $lock->release();
        }

        return $voice;
    }

    private function step(CallVoice $voice): void
    {
        if ($voice->status !== 'working') {
            return;
        }
        $transcript = CallTranscript::where('call_log_id', $voice->call_log_id)->first();
        if (! $transcript) {
            $this->startTranscript($voice->call);
        } elseif ($transcript->status === 'working') {
            $this->fetchTranscript($transcript);
        } elseif ($transcript->status === 'failed') {
            throw new RuntimeException((string) $transcript->error);
        } elseif ($voice->lines === null) {
            $from = $transcript->language ?? 'hi';
            $voice->update([
                'lines' => $from === $voice->language
                    ? $transcript->lines
                    : $this->sarvam->translate($transcript->lines, $from, $voice->language),
            ]);
            $this->finishWithoutAudio($voice, $from);
        } else {
            $this->speak($voice);
        }
    }

    private function startTranscript(CallLog $call): void
    {
        $audio = Http::timeout(60)->get((string) $call->safeRecordingUrl());
        if (! $audio->ok() || $audio->body() === '') {
            throw new RuntimeException("The recording could not be opened (HTTP {$audio->status()}).");
        }
        CallTranscript::create([
            'call_log_id' => $call->id,
            'status' => 'working',
            'job_id' => $this->sarvam->startTranscript($audio->body()),
        ]);
    }

    private function fetchTranscript(CallTranscript $transcript): void
    {
        try {
            $result = $this->sarvam->transcript((string) $transcript->job_id);
            if ($result !== null && ! $result['lines']) {
                throw new RuntimeException('No speech was found in this recording.');
            }
        } catch (RuntimeException $e) {
            $transcript->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 250)]);
            throw $e;
        }
        if ($result !== null) {
            $transcript->update(['status' => 'done', 'language' => $result['language'], 'lines' => $result['lines']]);
        } elseif ($transcript->created_at->lt(now()->subMinutes(30))) {
            $transcript->update(['status' => 'failed', 'error' => 'Sarvam did not answer in 30 minutes.']);
        }
    }

    /** The call was already in this language, or the language has no voice: the text is all there is. */
    private function finishWithoutAudio(CallVoice $voice, string $from): void
    {
        if ($from === $voice->language || ! Sarvam::canSpeak($voice->language)) {
            $this->done($voice);
        }
    }

    /** Ready: paid from the wallet now, once; a failed one costs nothing. */
    private function done(CallVoice $voice, ?string $audioPath = null): void
    {
        $voice->update(['status' => 'done', 'audio_path' => $audioPath]);
        $price = $this->price($voice->call);
        if ($price > 0) {
            $language = config("crm.languages.{$voice->language}.english");
            $this->wallet->debit(
                $this->tenant(),
                $price,
                'recording_voice',
                "voice:{$voice->call_log_id}:{$voice->language}",
                "Recording of call {$voice->call_log_id} in $language",
            );
        }
    }

    private function tenant(): Tenant
    {
        return Tenant::findOrFail(tenant('id'));
    }

    private function speak(CallVoice $voice): void
    {
        $path = 'call-voices/'.tenant('id')."/{$voice->call_log_id}-{$voice->language}.mp3";
        $text = implode("\n", array_column($voice->lines, 'text'));
        Storage::disk('local')->put($path, $this->sarvam->speak($text, $voice->language));
        $this->done($voice, $path);
    }
}
