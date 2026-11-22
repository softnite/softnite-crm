<?php

namespace App\Telephony\Operators;

use App\Support\Phone;
use App\Telephony\CallEvent;
use App\Telephony\Contracts\Operator;
use App\Telephony\UrlCallControl;
use App\Telephony\UrlDialer;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Vodafone Idea (VI) — "VCCS PingBack API".
 *
 * VI calls OUR URL for every call step, by GET or POST, as query string, form, JSON or XML:
 *   /hooks/vi/{token}/dial       agent being dialled     (show the lead on the agent's screen)
 *   /hooks/vi/{token}/attended   agent picked up
 *   /hooks/vi/{token}/post       call over (every call; "voice" = .wav recording URL)
 *   /hooks/vi/{token}/missed     missed call
 *
 * Fields: callid, dni, cli, starttime, endtime, ogstarttime, ogendtime (ddmmyyyyhh24miss),
 *         dtmf, agentname, agentnumber, dialstatus, totaldur, ogdur, voice.
 *
 * Outgoing masked calls (click-to-call) are NOT in VI's document yet. Until VI gives their API, Call Now works
 * through the web address the Admin saves in Settings (see App\Telephony\UrlDialer).
 */
class VodafoneIdea implements Operator
{
    public function key(): string
    {
        return 'vi';
    }

    public function payload(Request $request): array
    {
        $fields = array_merge($request->query(), $request->post());

        // JSON body
        if (! $fields || $request->isJson()) {
            $fields = array_merge($fields, (array) $request->json()->all());
        }

        // XML body, e.g. <call><callid>..</callid>…</call>
        $body = trim((string) $request->getContent());
        if (str_starts_with($body, '<')) {
            $xml = @simplexml_load_string($body, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
            if ($xml !== false) {
                $fields = array_merge($fields, json_decode(json_encode($xml), true) ?: []);
            }
        }

        // Field names in lower case, values as plain strings.
        $clean = [];
        foreach ($fields as $name => $value) {
            $clean[strtolower((string) $name)] = is_array($value) ? '' : trim((string) $value);
        }

        return $clean;
    }

    public function parse(Request $request, string $event): CallEvent
    {
        $f = $this->payload($request);

        return new CallEvent(
            event: $event,
            callId: $f['callid'] ?? '',
            direction: 'in',
            dni: Phone::clean($f['dni'] ?? '') ?: null,
            cli: Phone::clean($f['cli'] ?? '') ?: null,
            agentName: ($f['agentname'] ?? '') ?: null,
            agentNumber: Phone::clean($f['agentnumber'] ?? '') ?: null,
            dtmf: ($f['dtmf'] ?? '') ?: null,
            dialStatus: ($f['dialstatus'] ?? '') ?: null,
            startedAt: $this->time($f['starttime'] ?? null),
            endedAt: $this->time($f['endtime'] ?? null),
            agentStartedAt: $this->time($f['ogstarttime'] ?? null),
            agentEndedAt: $this->time($f['ogendtime'] ?? null),
            totalSeconds: (int) ($f['totaldur'] ?? 0),
            talkSeconds: (int) ($f['ogdur'] ?? 0),
            recordingUrl: ($f['voice'] ?? '') ?: null,
        );
    }

    public function canDialOut(): bool
    {
        return UrlDialer::configured();
    }

    public function dialOut(string $agentNumber, string $customerNumber, string $virtualNumber): string
    {
        return UrlDialer::dial($agentNumber, $customerNumber, $virtualNumber);
    }

    public function canControlCalls(): bool
    {
        return UrlCallControl::configured();
    }

    public function controlCall(string $action, string $callId, ?string $agentNumber = null, ?string $audioUrl = null): void
    {
        UrlCallControl::send($action, $callId, $agentNumber, $audioUrl);
    }

    /** "15112026103045" (ddmmyyyyhh24miss) → Carbon; anything unreadable → null. */
    private function time(?string $value): ?Carbon
    {
        $value = preg_replace('/\D/', '', (string) $value);
        if (strlen($value) !== 14) {
            return null;
        }

        try {
            return Carbon::createFromFormat('dmYHis', $value, 'Asia/Kolkata');
        } catch (\Throwable) {
            return null;
        }
    }
}
