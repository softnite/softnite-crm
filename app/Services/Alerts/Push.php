<?php

namespace App\Services\Alerts;

use App\Models\PushSubscription;
use App\Models\User;
use Throwable;

/** Notification on a person's phones and browsers, also when the app is closed. */
class Push
{
    public function __construct(private PushSender $sender) {}

    /** After the page is sent, so nobody waits for the push service. */
    public function later(User $person, string $title, string $text, string $url): void
    {
        if (! PushSubscription::where('user_id', $person->id)->exists()) {
            return;
        }
        $tenant = tenant();
        defer(fn () => $tenant->run(fn () => $this->send($person, $title, $text, $url)));
    }

    public function send(User $person, string $title, string $text, string $url): void
    {
        foreach (PushSubscription::where('user_id', $person->id)->get() as $phone) {
            try {
                $status = $this->sender->send($phone, ['title' => $title, 'body' => $text, 'url' => $url]);
                if (in_array($status, [404, 410], true)) {
                    $phone->delete(); // the app was removed, or the person switched notifications off
                }
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
