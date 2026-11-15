<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Billing\RazorpayTopUp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /hooks/razorpay — Razorpay tells us a wallet payment went through (even if the Admin closed the browser).
 * Checked with the X-Razorpay-Signature header and the webhook secret (config services.razorpay.webhook_secret).
 */
class RazorpayWebhookController extends Controller
{
    public function __invoke(Request $request, RazorpayTopUp $razorpay): JsonResponse
    {
        $ok = $razorpay->handleWebhook($request->getContent(), (string) $request->header('X-Razorpay-Signature'));

        return response()->json(['ok' => $ok], $ok ? 200 : 400);
    }
}
