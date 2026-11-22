<?php

namespace App\Services\Ai;

use App\Models\Central\PlatformSetting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Sarvam AI (Indian languages): recording → text, text → another language, text → spoken audio.
 * Docs: https://docs.sarvam.ai (batch speech-to-text, /translate, /text-to-speech), read on 22 Nov 2026.
 * Key: Softnite's own, Master → Paid services (stored encrypted). Sarvam bills per use; Admins pay from the wallet.
 */
class Sarvam
{
    private const URL = 'https://api.sarvam.ai';

    /** Our language code => Sarvam's. Ours are in config crm.languages. */
    private const CODES = ['or' => 'od-IN'];

    /** Languages Sarvam can read aloud (Assamese is text only). */
    private const SPOKEN = ['bn', 'en', 'gu', 'hi', 'kn', 'ml', 'mr', 'or', 'pa', 'ta', 'te'];

    private const TRANSLATE_LIMIT = 1900; // characters in one request (Sarvam: 2000)

    private const SPEAK_LIMIT = 2400; // characters in one request (Sarvam: 2500)

    public static function isReady(): bool
    {
        return filled(PlatformSetting::get('sarvam_api_key'));
    }

    public static function canSpeak(string $language): bool
    {
        return in_array($language, self::SPOKEN, true);
    }

    /** Sends a recording to be written down. @return string the job to ask for later with transcript() */
    public function startTranscript(string $audio): string
    {
        $job = $this->json(
            $this->api()->post('/speech-to-text/job/v1', [
                'job_parameters' => [
                    'model' => 'saaras:v4',
                    'mode' => 'transcribe',
                    'language_code' => 'unknown', // Sarvam finds the language
                    'with_diarization' => true, // who speaks
                ],
            ]),
        );
        $jobId = (string) ($job['job_id'] ?? '');
        $file = 'call.wav';
        $upload = $this->json($this->api()->post('/speech-to-text/job/v1/upload-files', ['job_id' => $jobId, 'files' => [$file]]));
        $url = (string) ($upload['upload_urls'][$file]['file_url'] ?? '');
        if ($jobId === '' || ! str_starts_with($url, 'https://')) {
            throw new RuntimeException('Sarvam did not give a place to upload the recording.');
        }
        $sent = Http::timeout(120)
            ->withHeaders(['x-ms-blob-type' => 'BlockBlob']) // the place is an Azure storage
            ->withBody($audio, 'audio/wav')
            ->put($url);
        if (! $sent->successful()) {
            throw new RuntimeException("The recording could not be sent to Sarvam (HTTP {$sent->status()}).");
        }
        $this->json($this->api()->post("/speech-to-text/job/v1/$jobId/start"));

        return $jobId;
    }

    /** @return ?array{language: ?string, lines: list<array{who: string, text: string}>} null = still working */
    public function transcript(string $jobId): ?array
    {
        $status = $this->json($this->api()->get("/speech-to-text/job/v1/$jobId/status"));
        $state = $status['job_state'] ?? '';
        if (in_array($state, ['Accepted', 'Pending', 'Running'], true)) {
            return null;
        }
        $file = $status['job_details'][0]['outputs'][0]['file_name'] ?? null;
        if ($state === 'Failed' || ! $file) {
            throw new RuntimeException('Sarvam could not write down this recording.');
        }
        $download = $this->json($this->api()->post('/speech-to-text/job/v1/download-files', ['job_id' => $jobId, 'files' => [$file]]));
        $url = (string) ($download['download_urls'][$file]['file_url'] ?? '');
        if (! str_starts_with($url, 'https://')) {
            throw new RuntimeException('Sarvam did not give the text of this recording.');
        }
        $result = $this->json(Http::timeout(60)->get($url));

        return ['language' => self::ourCode($result['language_code'] ?? null), 'lines' => $this->lines($result)];
    }

    /**
     * @param  list<array{who: string, text: string}>  $lines
     * @return list<array{who: string, text: string}>
     */
    public function translate(array $lines, string $from, string $to): array
    {
        $done = [];
        foreach ($this->pieces($lines) as $piece) {
            $answer = $this->json(
                $this->api()->post('/translate', [
                    'input' => implode("\n", array_column($piece, 'text')),
                    'source_language_code' => self::sarvamCode($from),
                    'target_language_code' => self::sarvamCode($to),
                    'model' => 'sarvam-translate:v1',
                ]),
            );
            $texts = preg_split('/\n+/', trim((string) ($answer['translated_text'] ?? '')));
            if (count($texts) === count($piece)) {
                foreach ($piece as $i => $line) {
                    $done[] = ['who' => $line['who'], 'text' => $texts[$i]];
                }
            } else {
                // The answer has other line breaks: keep the text, without who said it
                $done[] = ['who' => '', 'text' => implode("\n", $texts)];
            }
        }

        return $done;
    }

    /** The text read aloud. @return string MP3 */
    public function speak(string $text, string $language): string
    {
        $audio = '';
        foreach ($this->split($text, self::SPEAK_LIMIT) as $part) {
            $answer = $this->json(
                $this->api()->post('/text-to-speech', [
                    'text' => $part,
                    'language_code' => self::sarvamCode($language),
                    'model' => 'bulbul:v3',
                    'output_audio_codec' => 'mp3',
                ]),
            );
            foreach ($answer['audios'] ?? [] as $piece) {
                $audio .= base64_decode((string) $piece); // MP3 pieces play one after the other
            }
        }
        if ($audio === '') {
            throw new RuntimeException('Sarvam did not give any audio.');
        }

        return $audio;
    }

    /** Lines of one speaker that follow each other become one line. */
    private function lines(array $result): array
    {
        $lines = [];
        foreach ($result['diarized_transcript']['entries'] ?? [] as $entry) {
            $who = (string) ($entry['speaker_id'] ?? '');
            $text = trim(preg_replace('/\s+/', ' ', (string) ($entry['transcript'] ?? '')));
            $last = count($lines) - 1;
            if ($text === '') {
                continue;
            }
            if ($last >= 0 && $lines[$last]['who'] === $who && mb_strlen($lines[$last]['text'].$text) < self::TRANSLATE_LIMIT / 2) {
                $lines[$last]['text'] .= ' '.$text;
            } else {
                $lines[] = ['who' => $who, 'text' => $text];
            }
        }
        if (! $lines && trim((string) ($result['transcript'] ?? '')) !== '') {
            foreach ($this->split($result['transcript'], self::TRANSLATE_LIMIT) as $part) {
                $lines[] = ['who' => '', 'text' => $part];
            }
        }

        return $lines;
    }

    /** Lines put together into pieces that fit one request. */
    private function pieces(array $lines): array
    {
        $pieces = [];
        $length = 0;
        foreach ($lines as $line) {
            $size = mb_strlen($line['text']) + 1;
            if (! $pieces || $length + $size > self::TRANSLATE_LIMIT) {
                $pieces[] = [];
                $length = 0;
            }
            $pieces[count($pieces) - 1][] = $line;
            $length += $size;
        }

        return $pieces;
    }

    /** Cuts a text after a sentence or a word, never longer than $limit. @return list<string> */
    private function split(string $text, int $limit): array
    {
        $parts = [];
        $rest = trim($text);
        while (mb_strlen($rest) > $limit) {
            $head = mb_substr($rest, 0, $limit);
            $cut = max(array_map(fn (string $end) => (int) mb_strrpos($head, $end), ['।', '.', '?', "\n"])) + 1;
            if ($cut < $limit / 2) {
                $cut = (int) mb_strrpos($head, ' ') ?: $limit;
            }
            $parts[] = trim(mb_substr($rest, 0, $cut));
            $rest = trim(mb_substr($rest, $cut));
        }

        return $rest === '' ? $parts : [...$parts, $rest];
    }

    private static function sarvamCode(string $language): string
    {
        return self::CODES[$language] ?? "$language-IN";
    }

    private static function ourCode(?string $code): ?string
    {
        $found = array_search($code, self::CODES, true) ?: strtok((string) $code, '-');

        return $found && isset(config('crm.languages')[$found]) ? $found : null;
    }

    private function api(): PendingRequest
    {
        $key = PlatformSetting::get('sarvam_api_key');
        if (! $key) {
            throw new RuntimeException('This service is not set up yet. Please contact Softnite.');
        }

        return Http::baseUrl(self::URL)
            ->timeout(60)
            ->acceptJson()
            ->withHeaders(['api-subscription-key' => $key]);
    }

    /** The answer, or the reason in plain words. */
    private function json(Response $response): array
    {
        if (! $response->successful()) {
            throw new RuntimeException(match ($response->status()) {
                401, 403 => 'Sarvam did not accept the key. Please contact Softnite.',
                402 => 'The Sarvam credits are used up. Please contact Softnite.',
                429 => 'Sarvam is busy. Try again in a minute.',
                default => "Sarvam answered with an error (HTTP {$response->status()}).",
            });
        }

        return $response->json() ?? [];
    }
}
