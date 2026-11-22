<?php

namespace App\Services\Ai;

use App\Models\CallLog;
use App\Models\CallTranscript;
use App\Models\CallVoice;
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
 */
class RecordingVoice
{
    public function __construct(private Sarvam $sarvam) {}

    /** Starts it, or gives what is already there; a failed one starts again. */
    public function ask(CallLog $call, string $language): CallVoice
    {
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
            $voice->update(['status' => 'done']);
        }
    }

    private function speak(CallVoice $voice): void
    {
        $path = 'call-voices/'.tenant('id')."/{$voice->call_log_id}-{$voice->language}.mp3";
        $text = implode("\n", array_column($voice->lines, 'text'));
        Storage::disk('local')->put($path, $this->sarvam->speak($text, $voice->language));
        $voice->update(['status' => 'done', 'audio_path' => $path]);
    }
}
