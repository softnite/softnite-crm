<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Central\Tenant;
use App\Models\Central\WalletPayment;
use App\Services\Billing\RazorpayTopUp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Admin: my wallet balance, paid services and history, and "Add money online" with Razorpay.
 *   pay()     makes a Razorpay order and gives the browser what Checkout needs
 *   confirm() the browser sends Razorpay's answer back; the money is added after the signature check
 */
class WalletController extends Controller
{
    public function index(RazorpayTopUp $razorpay): Response
    {
        $tenant = Tenant::findOrFail(tenant('id'));

        return Inertia::render('admin/Wallet', [
            'balance' => (float) $tenant->wallet_balance,
            'videoEnabled' => (bool) $tenant->video_enabled,
            'videoRate' => (float) $tenant->video_rate_per_minute,
            'transactions' => $tenant->walletTransactions()->latest('id')->paginate(30)->through(fn ($t) => $t->toListArray()),
            'payments' => self::recentPayments($tenant->id),
            'online' => [
                'enabled' => $razorpay->isConfigured(),
                'min' => config('services.razorpay.min_amount'),
                'max' => config('services.razorpay.max_amount'),
            ],
        ]);
    }

    public function pay(Request $request, RazorpayTopUp $razorpay): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:'.config('services.razorpay.min_amount'), 'max:'.config('services.razorpay.max_amount')],
        ]);
        $me = $request->user();

        try {
            $order = $razorpay->createOrder(Tenant::findOrFail(tenant('id')), (float) $data['amount'], $me->name);
        } catch (RuntimeException $e) {
            return response()->json(['message' => __($e->getMessage())], 422);
        }

        return response()->json($order + [
            'name' => 'Softnite CRM',
            'description' => __('Wallet top-up'),
            'prefill' => ['name' => $me->name, 'email' => $me->email, 'contact' => $me->phone_1],
        ]);
    }

    public function confirm(Request $request, RazorpayTopUp $razorpay): JsonResponse
    {
        $data = $request->validate([
            'razorpay_order_id' => ['required', 'string', 'max:40'],
            'razorpay_payment_id' => ['required', 'string', 'max:40'],
            'razorpay_signature' => ['required', 'string', 'max:200'],
        ]);

        try {
            $payment = $razorpay->confirmCheckout(Tenant::findOrFail(tenant('id')), $data['razorpay_order_id'], $data['razorpay_payment_id'], $data['razorpay_signature']);
        } catch (RuntimeException $e) {
            return response()->json(['message' => __($e->getMessage())], 422);
        }
        session()->flash('success', __('₹:amount added to your wallet.', ['amount' => number_format((float) $payment->amount, 2)]));

        return response()->json(['ok' => true]);
    }

    /** Recent online payments of this Admin (shown under the history). */
    public static function recentPayments(string $tenantId): array
    {
        return WalletPayment::where('tenant_id', $tenantId)->latest('id')->limit(10)->get()
            ->map(fn (WalletPayment $p) => ['id' => $p->id, 'amount' => (float) $p->amount, 'status' => $p->status, 'at' => $p->created_at?->toIso8601String(), 'ref' => $p->razorpay_payment_id])->all();
    }
}
