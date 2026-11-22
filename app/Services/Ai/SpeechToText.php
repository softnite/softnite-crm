<?php

namespace App\Services\Ai;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Turns a call recording into text with Deepgram (pre-recorded audio API).
 * Claude reads text, not audio, so this step comes first.
 *
 * The recording is downloaded by our server (the operator's link may only work from our IP) and sent as bytes.
 * language=multi lets Deepgram follow Hindi–English mixing; other Indian languages depend on Deepgram's support.
 * Key: Settings → AI → Deepgram API key (stored encrypted).
 */
class SpeechToText
{
    public const URL = 'https://api.deepgram.com/v1/listen';

    /** @return array{text: string, language: ?string} */
    public function transcribe(string $recordingUrl): array
    {
        $key = Setting::secret('deepgram_api_key');
        if (! $key) {
            throw new RuntimeException('Deepgram API key is not saved in Settings.');
        }

        $audio = Http::timeout(60)->get($recordingUrl);
        if (! $audio->ok()) {
            throw new RuntimeException("Could not download the recording (HTTP {$audio->status()}).");
        }

        $response = Http::timeout(120)
            ->withHeaders(['Authorization' => "Token $key"])
            ->withBody($audio->body(), $audio->header('Content-Type') ?: 'audio/wav')
            ->post(
                self::URL.
                    '?'.
                    http_build_query([
                        'model' => 'nova-3',
                        'language' => 'multi',
                        'smart_format' => 'true',
                        'diarize' => 'true', // marks who speaks: agent / customer
                        'punctuate' => 'true',
                    ]),
            );
        if (! $response->ok()) {
            throw new RuntimeException("Speech-to-text failed (HTTP {$response->status()}).");
        }

        $channel = $response->json('results.channels.0');
        $paragraphs = collect($channel['alternatives'][0]['paragraphs']['paragraphs'] ?? [])
            ->map(
                fn ($p) => 'Speaker '.
                    (($p['speaker'] ?? 0) + 1).
                    ': '.
                    collect($p['sentences'] ?? [])
                        ->pluck('text')
                        ->implode(' '),
            )
            ->implode("\n");

        return [
            'text' => $paragraphs !== '' ? $paragraphs : (string) ($channel['alternatives'][0]['transcript'] ?? ''),
            'language' => $channel['detected_language'] ?? null,
        ];
    }
}
