<?php

namespace App\Services\Alerts;

use App\Models\Central\PlatformSetting;
use App\Models\PushSubscription;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;

/**
 * Talks to the push service of the phone's browser (free: Google, Apple, Mozilla). The server's key pair is made once
 * by itself and kept in the central settings; it must stay the same, or every phone has to ask again.
 */
class PushSender
{
    public function publicKey(): string
    {
        return $this->keys()['publicKey'];
    }

    /** @return int status of the push service: 201 sent, 404 / 410 the phone is gone */
    public function send(PushSubscription $phone, array $message): int
    {
        $push = new WebPush(['VAPID' => ['subject' => config('app.url')] + $this->keys()], ['TTL' => 86400], 15);
        $report = $push->sendOneNotification(
            Subscription::create([
                'endpoint' => $phone->endpoint,
                'keys' => ['p256dh' => $phone->public_key, 'auth' => $phone->auth_token],
            ]),
            json_encode($message, JSON_UNESCAPED_UNICODE),
        );

        return $report->getResponse()?->getStatusCode() ?? 0;
    }

    /** @return array{publicKey: string, privateKey: string} */
    private function keys(): array
    {
        if (! PlatformSetting::get('push_private_key')) {
            $keys = VAPID::createVapidKeys();
            PlatformSetting::put('push_public_key', $keys['publicKey']);
            PlatformSetting::put('push_private_key', $keys['privateKey'], secret: true);
        }

        return [
            'publicKey' => (string) PlatformSetting::get('push_public_key'),
            'privateKey' => (string) PlatformSetting::get('push_private_key'),
        ];
    }
}
