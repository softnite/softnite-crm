<?php

namespace App\Services\Billing;

use App\Models\Central\PlatformSetting;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Softnite's OWN Razorpay account (wallet recharges). Keys come from Master Admin → Billing settings.
 * Uses Razorpay Payment Links: https://razorpay.com/docs/api/payments/payment-links/
 */
class SoftniteRazorpay
{
    private const API = 'https://api.razorpay.com/v1/';

    public static function configured(): bool
    {
        return filled(PlatformSetting::get('razorpay_key_id')) && filled(PlatformSetting::get('razorpay_key_secret'));
    }

    /** "test" or "live" from the key id, null when not set. */
    public static function mode(): ?string
    {
        $id = (string) PlatformSetting::get('razorpay_key_id');

        return $id === '' ? null : (str_starts_with($id, 'rzp_live_') ? 'live' : 'test');
    }

    private function http()
    {
        if (! self::configured()) {
            throw new RuntimeException('Add Softnite\'s Razorpay keys in Billing settings first.');
        }

        return Http::withBasicAuth(
            (string) PlatformSetting::get('razorpay_key_id'),
            (string) PlatformSetting::get('razorpay_key_secret'),
        )
            ->acceptJson()
            ->asJson()
            ->timeout(30);
    }

    /** Read-only key check for the settings page. @return array{0: bool, 1: string} */
    public function test(): array
    {
        $res = $this->http()->get(self::API.'payment_links', ['count' => 1]);
        if ($res->successful()) {
            return [true, 'Connected to Softnite\'s Razorpay ('.strtoupper((string) self::mode()).' mode).'];
        }

        return [
            false,
            $res->status() === 401
                ? 'Razorpay rejected the Key ID / Key secret.'
                : 'Razorpay replied with error '.$res->status().'.',
        ];
    }

    public function createLink(array $data): array
    {
        return $this->handle($this->http()->post(self::API.'payment_links', $data));
    }

    public function fetchLink(string $id): array
    {
        return $this->handle($this->http()->get(self::API.'payment_links/'.$id));
    }

    public function cancelLink(string $id): array
    {
        return $this->handle($this->http()->post(self::API.'payment_links/'.$id.'/cancel'));
    }

    private function handle($res): array
    {
        if (! $res->successful()) {
            $msg = $res->json('error.description') ?? 'error '.$res->status();
            throw new RuntimeException('Razorpay: '.mb_substr((string) $msg, 0, 200));
        }

        return $res->json() ?? [];
    }
}
