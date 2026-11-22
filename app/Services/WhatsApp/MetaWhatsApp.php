<?php

namespace App\Services\WhatsApp;

use App\Models\Setting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * WhatsApp from the Admin's own Meta account (WhatsApp Cloud API), the same way as in the Softnite ERP.
 * Only approved templates (Meta's rule). Meta bills the Admin directly. Settings of one Admin:
 *   whatsapp_phone_number_id, whatsapp_waba_id, whatsapp_token (encrypted), whatsapp_template, whatsapp_language
 */
class MetaWhatsApp
{
    public const GRAPH = 'https://graph.facebook.com/v21.0/';

    /** The template needs two variables: {{1}} the person's name, {{2}} the message. */
    public const VARIABLES = 2;

    public static function isReady(): bool
    {
        return Setting::get('whatsapp_enabled') &&
            Setting::get('whatsapp_phone_number_id') &&
            Setting::get('whatsapp_token') &&
            Setting::get('whatsapp_template');
    }

    /**
     * @param  string  $phone  10-digit Indian number
     * @param  list<string>  $values  variables of the template, in order
     * @return string Meta's message id
     */
    public function sendTemplate(string $phone, array $values): string
    {
        // Meta refuses empty or multi-line variables
        $parameters = array_map(
            fn (string $value) => ['type' => 'text', 'text' => trim(preg_replace('/\s+/', ' ', $value)) ?: '-'],
            $values,
        );
        $response = $this->api()->post(Setting::get('whatsapp_phone_number_id').'/messages', [
            'messaging_product' => 'whatsapp',
            'to' => "91$phone",
            'type' => 'template',
            'template' => [
                'name' => Setting::get('whatsapp_template'),
                'language' => ['code' => Setting::get('whatsapp_language', 'en')],
                'components' => [['type' => 'body', 'parameters' => $parameters]],
            ],
        ]);
        if (! $response->successful()) {
            throw new RuntimeException(self::reason($response->json('error') ?? [], $response->status()));
        }

        return (string) $response->json('messages.0.id');
    }

    /** Reads the number and the template from Meta; no message is sent. @return array{0: bool, 1: string} */
    public function check(): array
    {
        $number = $this->api()->get((string) Setting::get('whatsapp_phone_number_id'), [
            'fields' => 'display_phone_number,verified_name',
        ]);
        if (! $number->successful()) {
            return [false, self::reason($number->json('error') ?? [], $number->status())];
        }
        $connected = __('Connected to :number (:name).', [
            'number' => $number->json('display_phone_number'),
            'name' => $number->json('verified_name'),
        ]);
        if (! Setting::get('whatsapp_waba_id')) {
            return [true, $connected.' '.__('Add the WhatsApp account ID to check the template too.')];
        }
        [$ok, $template] = $this->checkTemplate();

        return [$ok, "$connected $template"];
    }

    /** @return array{0: bool, 1: string} */
    private function checkTemplate(): array
    {
        $name = (string) Setting::get('whatsapp_template');
        $answer = $this->api()->get(Setting::get('whatsapp_waba_id').'/message_templates', [
            'name' => $name,
            'fields' => 'name,status,language,components',
        ]);
        if (! $answer->successful()) {
            return [false, self::reason($answer->json('error') ?? [], $answer->status())];
        }
        $template = collect($answer->json('data') ?? [])->first(
            fn (array $t) => $t['name'] === $name && $t['language'] === Setting::get('whatsapp_language', 'en'),
        );
        if (! $template) {
            return [false, __('The template ":name" is not in this WhatsApp account in the chosen language.', ['name' => $name])];
        }
        $body = (string) (collect($template['components'] ?? [])->firstWhere('type', 'BODY')['text'] ?? '');
        $variables = preg_match_all('/\{\{\d+\}\}/', $body);
        if ($variables !== self::VARIABLES) {
            return [false, __('The template must have 2 variables, it has :count.', ['count' => $variables])];
        }
        $approved = $template['status'] === 'APPROVED';

        return [$approved, $approved ? __('The template is approved.') : __('The template is not approved by Meta yet.')];
    }

    /** Meta's error in plain words. */
    public static function reason(array $error, int $status): string
    {
        return match ((int) ($error['code'] ?? 0)) {
            190 => __('The access token is wrong or expired. Make a permanent System User token.'),
            10, 200 => __('The token has no WhatsApp permission.'),
            132001 => __('Template not found in this language. Check its name and language.'),
            132000 => __('The template has another number of variables.'),
            131030 => __('This number is not allowed yet (test number list in Meta).'),
            131026 => __('This number is not on WhatsApp.'),
            131042 => __('Meta needs a payment method (WhatsApp Manager).'),
            133010 => __('This phone number is not registered on the Cloud API yet.'),
            default => mb_substr((string) ($error['error_user_msg'] ?? ($error['message'] ?? "HTTP $status")), 0, 200),
        };
    }

    private function api(): PendingRequest
    {
        $token = trim((string) Setting::secret('whatsapp_token'));

        return Http::baseUrl(self::GRAPH)
            ->timeout(20)
            ->acceptJson()
            ->withToken(preg_replace('/^Bearer\s+/', '', $token));
    }
}
