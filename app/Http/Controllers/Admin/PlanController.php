<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Central\Tenant;
use App\Models\Central\WalletInvoice;
use App\Models\User;
use App\Services\Billing\AgentBilling;
use App\Services\Billing\PlanRenewal;
use App\Services\Billing\WalletRecharge;
use App\Services\Billing\YearlyMaintenance;
use App\Support\Qr;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Admin → Plan: the package, what is paid from the wallet, Renew (from the wallet) and the yearly maintenance bill.
 * While the plan or the maintenance is over, this is the only screen that opens (EnsureMayUseApp).
 * Paying a bill, checking it and its PDF use the wallet's bill routes (WalletController::check / status / pdf).
 */
class PlanController extends Controller
{
    public const MONTHS = [1, 3, 6, 12];

    public function index(WalletRecharge $billing, YearlyMaintenance $maintenance): Response
    {
        $tenant = Tenant::with('package')->findOrFail(tenant('id'));
        $package = $tenant->package;
        $counts = WalletRecharge::agentCounts($tenant);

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
            'expired' => $tenant->isExpired(),
            'maintenance' => $this->maintenanceState($tenant, $maintenance),
            'bills' => WalletInvoice::where('tenant_id', $tenant->id)
                ->whereIn('kind', [WalletInvoice::KIND_RENEWAL, WalletInvoice::KIND_MAINTENANCE])
                ->latest('id')
                ->limit(20)
                ->get()
                ->map(fn ($i) => $i->toListArray()),
        ]);
    }

    /** The price of the chosen months is taken from the wallet; "valid till" moves forward. */
    public function renew(Request $request, PlanRenewal $renewal): RedirectResponse
    {
        $data = $request->validate(['months' => ['required', Rule::in(self::MONTHS)]]);
        $tenant = Tenant::with('package')->findOrFail(tenant('id'));
        abort_if($tenant->paysFromWallet(), 422, 'This plan has no valid-till date.');
        try {
            $tenant = $renewal->fromWallet($tenant, (int) $data['months']);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Renewed till :date.', ['date' => $tenant->expiry_date->format('d M Y')]));
    }

    /** Makes the yearly maintenance bill, when the nightly run has not made it yet. */
    public function maintenance(Request $request, YearlyMaintenance $maintenance): RedirectResponse
    {
        $tenant = Tenant::with('package')->findOrFail(tenant('id'));
        $isNear = $tenant->maintenance_until?->lte(today()->addDays(YearlyMaintenance::DAYS_BEFORE));
        $bill = $isNear ? $maintenance->bill($tenant, $request->user()->name) : null;

        return $bill
            ? back()->with('success', __('Bill :no is ready.', ['no' => $bill->invoice_no]))
            : back()->with('error', __('There is nothing to pay now.'));
    }

    /** Yearly maintenance of this Admin, or null when the package has none. */
    private function maintenanceState(Tenant $tenant, YearlyMaintenance $maintenance): ?array
    {
        $fee = (float) ($tenant->package->maintenance_fee ?? 0);
        if ($fee <= 0) {
            return null;
        }
        $open = $maintenance->openBill($tenant);

        return [
            'fee' => $fee,
            'until' => $tenant->maintenance_until?->toDateString(),
            'days_left' => $tenant->maintenance_until ? (int) today()->diffInDays($tenant->maintenance_until, false) : null,
            'near' => (bool) $tenant->maintenance_until?->lte(today()->addDays(YearlyMaintenance::DAYS_BEFORE)),
            'bill' => $open
                ? [
                    'id' => $open->id,
                    'no' => $open->invoice_no,
                    'amount' => (float) $open->taxable,
                    'total' => (float) $open->total,
                    'url' => $open->razorpay_link_url,
                    'qr' => $open->razorpay_link_url ? Qr::svg($open->razorpay_link_url, 220) : null,
                ]
                : null,
        ];
    }
}
