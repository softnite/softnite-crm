<?php

namespace App\Services\Billing;

use App\Models\Central\Tenant;
use App\Models\Central\WalletPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Add money to an Admin's wallet with Razorpay (Softnite's Razorpay account, config services.razorpay).
 *
 *   1. createOrder()     our server asks Razorpay for an "order" of ₹X  → the Admin's browser opens Razorpay Checkout
 *   2. confirmCheckout() after paying, the browser sends back order id + payment id + signature; we check the
 *                        signature with our secret and add the money
 *   3. handleWebhook()   Razorpay also tells our server directly (in case the browser was closed) — same result
 * Money is added only once per order, whichever of 2 or 3 comes first (markPaid).
 */
class RazorpayTopUp
{
    private const API = 'https://api.razorpay.com/v1';

    public function __construct(private Wallet $wallet) {}

    public function isConfigured(): bool
    {
        return (bool) (config('services.razorpay.key_id') && config('services.razorpay.key_secret'));
    }

    /** @return array{key: string, order_id: string, amount: int, currency: string} what Razorpay Checkout needs */
    public function createOrder(Tenant $tenant, float $amount, string $paidBy): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Online payment is not set up yet.');
        }
        $paise = (int) round($amount * 100);

        $response = Http::withBasicAuth(config('services.razorpay.key_id'), config('services.razorpay.key_secret'))
            ->timeout(15)->acceptJson()
            ->post(self::API.'/orders', [
                'amount' => $paise,
                'currency' => 'INR',
                'receipt' => 'wallet-'.$tenant->id.'-'.now()->format('YmdHis'),
                'notes' => ['tenant' => $tenant->id, 'purpose' => 'Softnite CRM wallet'],
            ]);
        if ($response->failed() || ! $response->json('id')) {
            throw new RuntimeException('Razorpay did not create the order. Please try again.');
        }

        WalletPayment::create([
            'tenant_id' => $tenant->id,
            'amount' => $paise / 100,
            'razorpay_order_id' => $response->json('id'),
            'paid_by' => $paidBy,
        ]);

        return ['key' => config('services.razorpay.key_id'), 'order_id' => $response->json('id'), 'amount' => $paise, 'currency' => 'INR'];
    }

    /** Browser came back from Checkout. Returns the payment when the signature is right. */
    public function confirmCheckout(Tenant $tenant, string $orderId, string $paymentId, string $signature): WalletPayment
    {
        $expected = hash_hmac('sha256', $orderId.'|'.$paymentId, (string) config('services.razorpay.key_secret'));
        if (! hash_equals($expected, $signature)) {
            throw new RuntimeException('The payment could not be confirmed.');
        }
        $payment = WalletPayment::where('tenant_id', $tenant->id)->where('razorpay_order_id', $orderId)->firstOrFail();

        return $this->markPaid($payment, $paymentId);
    }

    /** Razorpay server → our server. Returns false when the signature is wrong. */
    public function handleWebhook(string $rawBody, string $signature): bool
    {
        $secret = (string) config('services.razorpay.webhook_secret');
        if ($secret === '' || ! hash_equals(hash_hmac('sha256', $rawBody, $secret), $signature)) {
            return false;
        }

        $event = json_decode($rawBody, true) ?: [];
        $entity = $event['payload']['payment']['entity'] ?? [];
        $orderId = $entity['order_id'] ?? ($event['payload']['order']['entity']['id'] ?? null);
        $payment = $orderId ? WalletPayment::where('razorpay_order_id', $orderId)->first() : null;
        if (! $payment) {
            return true; // not one of our wallet orders — nothing to do
        }

        match ($event['event'] ?? '') {
            'payment.captured', 'order.paid' => $this->markPaid($payment, (string) ($entity['id'] ?? $payment->razorpay_payment_id)),
            'payment.failed' => $payment->status === 'created' ? $payment->update(['status' => 'failed']) : null,
            default => null,
        };

        return true;
    }

    /** Add the money once: the payment row is locked, so the browser and the webhook can't both add it. */
    private function markPaid(WalletPayment $payment, string $paymentId): WalletPayment
    {
        return DB::connection($payment->getConnectionName())->transaction(function () use ($payment, $paymentId) {
            $row = WalletPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($row->status !== 'paid') {
                $row->update(['status' => 'paid', 'razorpay_payment_id' => $paymentId, 'paid_at' => now()]);
                $this->wallet->creditOnce($row->tenant, (float) $row->amount, 'online', $row->razorpay_order_id,
                    "Razorpay {$paymentId} · paid by {$row->paid_by}");
            }

            return $row;
        });
    }
}
