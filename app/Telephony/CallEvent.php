<?php

namespace App\Telephony;

use Illuminate\Support\Carbon;

/**
 * One call update from any operator, in our own words.
 * Each operator class turns its own webhook format into this, so the rest of the app never
 * needs to know which operator sent it.
 */
final class CallEvent
{
    public const DIAL = 'dial';         // an agent's phone is ringing (show the lead on the agent's screen)

    public const ATTENDED = 'attended'; // the agent picked up

    public const POST = 'post';         // the call is over (durations, status, recording)

    public const MISSED = 'missed';     // nobody picked up

    public function __construct(
        public readonly string $event,
        public readonly string $callId,
        public readonly string $direction = 'in',       // in | out
        public readonly ?string $dni = null,             // our virtual number
        public readonly ?string $cli = null,             // customer number (10 digits)
        public readonly ?string $agentName = null,
        public readonly ?string $agentNumber = null,     // agent's phone the operator rang (10 digits)
        public readonly ?string $dtmf = null,            // IVR key pressed
        public readonly ?string $dialStatus = null,      // Success, Agent Busy, No Answer …
        public readonly ?Carbon $startedAt = null,
        public readonly ?Carbon $endedAt = null,
        public readonly ?Carbon $agentStartedAt = null,
        public readonly ?Carbon $agentEndedAt = null,
        public readonly int $totalSeconds = 0,
        public readonly int $talkSeconds = 0,
        public readonly ?string $recordingUrl = null,
    ) {}

    public function wasAnswered(): bool
    {
        return $this->dialStatus !== null && strcasecmp($this->dialStatus, 'Success') === 0;
    }
}
