<?php

namespace App\Telephony;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Hold, resume and transfer of a live call through a web address the operator gives, without new code.
 * Admin → Settings saves a URL with these place-holders:
 *   {action}  hold | resume | transfer
 *   {callid}  the operator's id of the call
 *   {agent}   phone number of the next agent (transfer only)
 *   {audio}   address of the hold music (empty when the Admin uploaded none)
 * GET puts everything in the URL; POST also sends them as JSON.
 */
class UrlCallControl
{
    public static function configured(): bool
    {
        return (bool) Setting::secret('call_control_url');
    }

    public static function send(string $action, string $callId, ?string $agentNumber = null, ?string $audioUrl = null): void
    {
        $template = (string) Setting::secret('call_control_url');
        if ($template === '') {
            throw new RuntimeException('Hold and transfer are not set up in Settings.');
        }
        $values = ['action' => $action, 'callid' => $callId, 'agent' => (string) $agentNumber, 'audio' => (string) $audioUrl];
        $url = $template;
        foreach ($values as $name => $value) {
            $url = str_replace('{'.$name.'}', rawurlencode($value), $url);
        }
        UrlDialer::assertPublicHttps($url);

        $response =
            Setting::get('call_control_method', 'GET') === 'POST'
                ? Http::timeout(10)->acceptJson()->post($url, $values)
                : Http::timeout(10)->acceptJson()->get($url);

        if ($response->failed()) {
            throw new RuntimeException('The operator did not accept it (HTTP '.$response->status().').');
        }
    }
}
