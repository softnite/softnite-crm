<?php

namespace App\Services\WhatsApp;

use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsAppMessage;
use App\Support\Phone;
use RuntimeException;
use Throwable;

/** Notifications on WhatsApp: only the kinds the Admin switched on, only to people with a mobile number. */
class WhatsAppAlerts
{
    /** Kinds of App\Models\Alert the Admin can switch on, with their name on the screen. */
    public const KINDS = [
        'leads' => 'Agent: new leads',
        'payslip' => 'Agent: salary slip',
        'training' => 'Agent: new training',
        'callback_due' => 'Agent: call back now',
        'leave' => 'Leave asked, approved or rejected',
        'idle' => 'Partner: agent idle for 20 minutes',
        'missed_call' => 'Partner: missed incoming call',
        'missed_callback' => 'Partner: missed call-back',
    ];

    public function __construct(private MetaWhatsApp $meta) {}

    /** After the page is sent, so nobody waits for Meta. */
    public function later(User $person, string $kind, string $text): void
    {
        $isOn = in_array($kind, Setting::get('whatsapp_kinds', []), true) && MetaWhatsApp::isReady();
        if (! $isOn || $this->numberOf($person) === null) {
            return;
        }
        $tenant = tenant();
        defer(fn () => $tenant->run(fn () => $this->send($person, $kind, $text)));
    }

    public function send(User $person, string $kind, string $text): WhatsAppMessage
    {
        $phone = (string) $this->numberOf($person);
        $row = new WhatsAppMessage(['user_id' => $person->id, 'phone' => $phone, 'kind' => $kind, 'text' => mb_substr($text, 0, 500)]);
        try {
            $row->fill(['status' => 'sent', 'meta_id' => $this->meta->sendTemplate($phone, [$person->name, $text])]);
        } catch (Throwable $e) {
            report_if(! $e instanceof RuntimeException, $e);
            $row->fill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 250)]);
        }
        $row->save();

        return $row;
    }

    /** The person's own mobile; a partner login without one gets it on the company's mobile. */
    private function numberOf(User $person): ?string
    {
        foreach ([$person->mobile, $person->phone_1, $person->isPartner() ? $person->partner?->mobile : null] as $number) {
            $phone = Phone::clean((string) $number);
            if (Phone::isValid($phone)) {
                return $phone;
            }
        }

        return null;
    }
}
