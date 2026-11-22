<?php

namespace App\Services\Video;

use App\Models\Central\GroupCallUsage;
use App\Models\Central\PlatformSetting;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Softnite's media server for group video calls: LiveKit Cloud (free plan) or an own LiveKit server; only the address and
 * the keys differ. Keys: Master → Group video. A person's browser gets a short pass (token) for one room only.
 * Docs: https://docs.livekit.io/home/get-started/authentication/ and /reference/server/server-apis/
 */
class LiveKit
{
    /** The pass is needed only to get in; LiveKit renews it while the person is connected. */
    private const PASS_MINUTES = 10;

    public static function isReady(): bool
    {
        return filled(self::url()) &&
            filled(PlatformSetting::get('livekit_api_key')) &&
            filled(PlatformSetting::get('livekit_api_secret'));
    }

    /** wss://… for the browsers */
    public static function url(): string
    {
        return (string) PlatformSetting::get('livekit_url', '');
    }

    /** Minutes of all people a month (free plan: 5,000); 0 = no limit. */
    public static function monthlyLimit(): int
    {
        return (int) PlatformSetting::get('livekit_monthly_minutes', 5000);
    }

    public static function limitReached(): bool
    {
        return self::monthlyLimit() > 0 && GroupCallUsage::thisMonth() >= self::monthlyLimit();
    }

    /** The pass of one person for one room. */
    public function pass(string $room, string $identity, string $name): string
    {
        return $this->token(
            [
                'room' => $room,
                'roomJoin' => true,
                'canPublish' => true,
                'canSubscribe' => true,
                'canPublishData' => false,
            ],
            ['sub' => $identity, 'name' => $name],
        );
    }

    /** Closes the room: everyone still connected is sent out. */
    public function closeRoom(string $room): void
    {
        $response = $this->server('DeleteRoom', ['room' => $room], ['roomCreate' => true]);
        if (! $response->successful() && $response->status() !== 404) {
            throw new RuntimeException($this->reason($response));
        }
    }

    /** Asks the server with the saved keys; nothing is changed. @return array{0: bool, 1: string} */
    public function check(): array
    {
        $response = $this->server('ListRooms', (object) [], ['roomList' => true]);

        return $response->successful() ? [true, 'Connected to LiveKit.'] : [false, $this->reason($response)];
    }

    private function server(string $method, array|object $body, array $grant): Response
    {
        return Http::baseUrl(preg_replace('/^wss:/', 'https:', self::url()))
            ->timeout(15)
            ->acceptJson()
            ->asJson()
            ->withToken($this->token($grant))
            ->post("/twirp/livekit.RoomService/$method", $body);
    }

    /** A signed JWT (HS256), the way LiveKit wants it. */
    private function token(array $grant, array $more = []): string
    {
        if (! self::isReady()) {
            throw new RuntimeException('Group video is not set up yet.');
        }
        $claims = $more + [
            'iss' => PlatformSetting::get('livekit_api_key'),
            'nbf' => now()->subMinute()->timestamp, // clocks may differ a little
            'exp' => now()->addMinutes(self::PASS_MINUTES)->timestamp,
            'video' => $grant,
        ];
        $head = $this->encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $body = $this->encode(json_encode($claims, JSON_UNESCAPED_UNICODE));
        $signature = hash_hmac('sha256', "$head.$body", (string) PlatformSetting::get('livekit_api_secret'), true);

        return "$head.$body.".$this->encode($signature);
    }

    private function encode(string $text): string
    {
        return rtrim(strtr(base64_encode($text), '+/', '-_'), '=');
    }

    private function reason(Response $response): string
    {
        return match ($response->status()) {
            401, 403 => 'LiveKit did not accept the keys.',
            404 => 'This address is not a LiveKit server.',
            429 => 'The LiveKit plan is used up for now.',
            default => "LiveKit answered with an error (HTTP {$response->status()}).",
        };
    }
}
