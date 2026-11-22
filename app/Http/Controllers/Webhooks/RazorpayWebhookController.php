<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Central\PlatformSetting;
use App\Models\Central\WalletInvoice;
use App\Services\Billing\WalletRecharge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * POST /hooks/razorpay — webhook from SOFTNITE's own Razorpay: payment_link.paid → the wallet bill is paid and the
 * money goes into the Admin's wallet. Checked with X-Razorpay-Signature and the webhook secret (Billing settings).
 */
class RazorpayWebhookController extends Controller
{
    public function __invoke(Request $request, WalletRecharge $recharge): JsonResponse
    {
        $secret = (string) PlatformSetting::get('razorpay_webhook_secret');
        $raw = $request->getContent();
        if (
            $secret === '' ||
            ! hash_equals(hash_hmac('sha256', $raw, $secret), (string) $request->header('X-Razorpay-Signature'))
        ) {
            Log::warning('Softnite Razorpay webhook: bad or missing signature');

            return response()->json(['ok' => false], 401);
        }

        $json = json_decode($raw, true) ?: [];
        if (($json['event'] ?? null) !== 'payment_link.paid') {
            return response()->json(['ok' => true, 'ignored' => $json['event'] ?? null]);
        }

        $link = $json['payload']['payment_link']['entity'] ?? [];
        $payment = $json['payload']['payment']['entity'] ?? [];
        $invoice =
            WalletInvoice::where('razorpay_link_id', $link['id'] ?? '')->first() ??
            WalletInvoice::find($link['notes']['wallet_invoice_id'] ?? 0);
        if (! $invoice) {
            return response()->json(['ok' => true, 'unknown_link' => true]);
        }

        $recharge->markPaid(
            $invoice,
            'razorpay',
            $payment['id'] ?? null,
            isset($payment['created_at']) ? Carbon::createFromTimestamp((int) $payment['created_at']) : now(),
            $payment['id'] ?? null,
        );

        return response()->json(['ok' => true]);
    }
}
