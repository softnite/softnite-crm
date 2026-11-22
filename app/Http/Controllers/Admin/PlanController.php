<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Central\Tenant;
use App\Models\Central\WalletInvoice;
use App\Models\User;
use App\Services\Billing\AgentBilling;
use App\Services\Billing\SoftniteRazorpay;
use App\Services\Billing\WalletRecharge;
use App\Support\Qr;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin → Plan: the package, "valid till", and Renew (same flow as the wallet recharge):
 * Softnite's GST bill for the months chosen → Razorpay link + QR → paid → "valid till" moves forward by itself.
 * Paying, checking and the PDF use the wallet's bill routes (WalletController::check / status / pdf).
 */
class PlanController extends Controller
{
    public const MONTHS = [1, 3, 6, 12];

    public function index(WalletRecharge $billing): Response
    {
        $tenant = Tenant::with('package')->findOrFail(tenant('id'));
        $package = $tenant->package;
        $counts = WalletRecharge::agentCounts($tenant);
        $open = WalletInvoice::where('tenant_id', $tenant->id)
            ->where('kind', WalletInvoice::KIND_RENEWAL)
            ->where('status', WalletInvoice::UNPAID)
            ->whereNotNull('razorpay_link_url')
            ->latest('id')
            ->first();

        return Inertia::render('admin/Plan', [
            // Wallet billing: each agent's month is paid from the wallet (no renewal bill, no "valid till").
            'walletMode' => $tenant->paysFromWallet(),
            'agents' => User::where('role', User::AGENT)->orderBy('name')->get()->map(
                fn (User $a) => [
                    'id' => $a->id,
                    'name' => $a->name,
                    'kind' => $a->agent_kind,
                    'active' => $a->is_active,
                    'hold' => $a->billing_hold,
                    'fee' => AgentBilling::fee($tenant, $a),
                    'paid_from' => $a->cycle_start?->toDateString(),
                    'paid_until' => $a->billed_until?->toDateString(),
                ],
            ),
            'balance' => (float) $tenant->wallet_balance,
            'plan' => [
                'package' => $package?->name,
                'valid_till' => $tenant->expiry_date?->toDateString(),
                'days_left' => $tenant->expiry_date ? (int) today()->diffInDays($tenant->expiry_date, false) : null,
                'seats' => $package?->max_agents,
                'price_per_agent' => (float) ($package?->price_per_agent ?? 0),
                'price_per_ai_agent' => (float) ($package?->price_per_ai_agent ?? 0),
                'minute_human' => $tenant->minuteRate('human'),
                'minute_ai' => $tenant->minuteRate('ai'),
            ],
            'quotes' => $package
                ? collect(self::MONTHS)
                    ->map(
                        fn ($m) => $billing->renewalQuote(
                            $tenant,
                            $package,
                            $m,
                            $counts['human'] ? max(1, $counts['human']) : 1,
                            $counts['ai'],
                        ) + ['period' => collect(WalletRecharge::nextPeriod($tenant, $m))->map->toDateString()->all()],
                    )
                    ->all()
                : [],
            'gst' => WalletRecharge::settings()['gst_rate'],
            'online' => SoftniteRazorpay::configured(),
            'pending' => $open
                ? [
                    'id' => $open->id,
                    'no' => $open->invoice_no,
                    'amount' => (float) $open->taxable,
                    'total' => (float) $open->total,
                    'months' => $open->months,
                    'url' => $open->razorpay_link_url,
                    'qr' => Qr::svg($open->razorpay_link_url, 220),
                ]
                : null,
            'bills' => WalletInvoice::where('tenant_id', $tenant->id)
                ->where('kind', WalletInvoice::KIND_RENEWAL)
                ->latest('id')
                ->limit(20)
                ->get()
                ->map(fn ($i) => $i->toListArray()),
        ]);
    }

    public function renew(Request $request, WalletRecharge $billing): RedirectResponse
    {
        abort_unless(SoftniteRazorpay::configured(), 422, __('Online payment is not set up yet — contact Softnite.'));
        $data = $request->validate(['months' => ['required', Rule::in(self::MONTHS)]]);
        $tenant = Tenant::with('package')->findOrFail(tenant('id'));
        abort_unless(
            $tenant->package &&
                ((float) $tenant->package->price_per_agent > 0 || (float) $tenant->package->price_per_ai_agent > 0),
            422,
            __('Your package has no price yet — contact Softnite.'),
        );

        // One unpaid renewal at a time: an older one is cancelled.
        foreach (
            WalletInvoice::where('tenant_id', $tenant->id)
                ->where('kind', WalletInvoice::KIND_RENEWAL)
                ->where('status', WalletInvoice::UNPAID)
                ->get() as $old
        ) {
            rescue(fn () => $billing->cancel($old, 'Replaced by a new renewal'), report: false);
        }
        $invoice = $billing->createRenewal($tenant, $tenant->package, (int) $data['months'], askedBy: $request->user()->name);
        try {
            $billing->paymentLink($invoice);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', __('Could not open Razorpay right now — try again in a minute.'));
        }

        return back()->with(
            'success',
            __('Renewal bill :no is ready — scan the QR or press Pay now.', ['no' => $invoice->invoice_no]),
        );
    }
}
