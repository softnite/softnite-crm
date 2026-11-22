<?php

namespace App\Telephony;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Click-to-call ("Call Now") through a web address the operator gives, without new code.
 * Admin → Settings → Call Now saves a URL with these place-holders:
 *   {agent}     the agent's own mobile (rings first)
 *   {customer}  the lead's number (never shown to the agent)
 *   {number}    our virtual number, shown to the customer
 * e.g.  https://api.operator.in/c2c?key=SECRET&agent={agent}&cust={customer}&did={number}
 * GET puts everything in the URL; POST also sends agent / customer / number as JSON.
 *
 * When an operator needs more (signed requests, tokens …) write it in that operator's class instead.
 */
class UrlDialer
{
    public static function configured(): bool
    {
        return (bool) Setting::secret('click_to_call_url');
    }

    /** @return string what the operator answered (often a call id) */
    public static function dial(string $agent, string $customer, string $number): string
    {
        $template = (string) Setting::secret('click_to_call_url');
        if ($template === '') {
            throw new RuntimeException('Call Now is not set up in Settings.');
        }

        $values = ['{agent}' => $agent, '{customer}' => $customer, '{number}' => $number];
        $url = strtr($template, array_map('rawurlencode', $values));
        self::assertPublicHttps($url);

        $response =
            Setting::get('click_to_call_method', 'GET') === 'POST'
                ? Http::timeout(10)
                    ->acceptJson()
                    ->post($url, ['agent' => $agent, 'customer' => $customer, 'number' => $number])
                : Http::timeout(10)->acceptJson()->get($url);

        if ($response->failed()) {
            throw new RuntimeException('The operator did not accept the call (HTTP '.$response->status().').');
        }

        return mb_substr($response->body(), 0, 200);
    }

    /** Only https addresses on the internet — never our own server or the office network. */
    public static function assertPublicHttps(string $url): void
    {
        $parts = parse_url($url);
        $host = $parts['host'] ?? '';
        if (($parts['scheme'] ?? '') !== 'https' || $host === '') {
            throw new RuntimeException('The Call Now address must start with https://');
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new RuntimeException('The Call Now address points to a private network.');
            }
        }
    }
}
