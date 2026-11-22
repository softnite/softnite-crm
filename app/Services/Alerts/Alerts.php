<?php

namespace App\Services\Alerts;

use App\Mail\AlertMail;
use App\Models\Alert;
use App\Models\User;
use App\Services\WhatsApp\WhatsAppAlerts;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends a notification: a line in the app, a notification on the phone (also when the app is closed), an email when the
 * mail server is set up, and WhatsApp when the Admin connected it and switched this kind on.
 */
class Alerts
{
    public function __construct(private Push $push, private WhatsAppAlerts $whatsApp) {}

    /**
     * @param  iterable<User>  $people
     * @param  string  $text  English text with :placeholders (translated for each reader)
     * @param  ?string  $ref  the same ref reaches a person only once
     */
    public function send(
        iterable $people,
        string $kind,
        string $text,
        array $params = [],
        ?string $url = null,
        ?string $ref = null,
    ): void {
        foreach ($people as $person) {
            $alert =
                $ref === null
                    ? new Alert(['user_id' => $person->id])
                    : Alert::firstOrNew(['user_id' => $person->id, 'ref' => $ref]);
            if ($alert->exists) {
                continue;
            }
            $alert->fill(['kind' => $kind, 'text' => $text, 'params' => $params, 'url' => $url])->save();
            $message = __($text, $params, $person->locale);
            $this->email($person, $message);
            $this->push->later($person, (string) tenant('company_name'), $message, $url ?? $person->homeUrl());
            $this->whatsApp->later($person, $kind, $message);
        }
    }

    public static function unreadFor(User $user): int
    {
        return Alert::where('user_id', $user->id)->unread()->count();
    }

    /** After the page is sent, so nobody waits for the mail server. */
    private function email(User $person, string $message): void
    {
        if (! $person->email || in_array(config('mail.default'), ['log', 'array', null], true)) {
            return;
        }
        $to = $person->email;
        $mail = new AlertMail($message, (string) tenant('company_name'));
        defer(function () use ($to, $mail) {
            try {
                Mail::to($to)->send($mail);
            } catch (Throwable $e) {
                report($e);
            }
        });
    }
}
