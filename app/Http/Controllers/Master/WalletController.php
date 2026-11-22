<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Central\MasterAuditLog;
use App\Models\Central\Tenant;
use App\Models\Central\WalletInvoice;
use App\Services\Billing\AgentBilling;
use App\Services\Billing\BillingMode;
use App\Services\Billing\ServicePrices;
use App\Services\Billing\Wallet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Master Admin: one Admin's wallet and paid services.
 *   - add money after the Admin pays Softnite (or correct a mistake with a minus amount)
 *   - switch video calls on / off and set ₹ per minute
 * Every change is written to master_audit_logs.
 */
class WalletController extends Controller
{
    public function show(Tenant $tenant): Response
    {
        return Inertia::render('master/AdminWallet', [
            'admin' => [
                'id' => $tenant->id,
                'company_name' => $tenant->company_name,
                'balance' => (float) $tenant->wallet_balance,
                'video_enabled' => (bool) $tenant->video_enabled,
                'video_rate_per_minute' => (float) $tenant->video_rate_per_minute,
                'package_id' => $tenant->package_id,
                // ₹ per talk minute: this Admin's own price (null = package price), and the package's price
                'minute_rate_human' => $tenant->minute_rate_human !== null ? (float) $tenant->minute_rate_human : null,
                'minute_rate_ai' => $tenant->minute_rate_ai !== null ? (float) $tenant->minute_rate_ai : null,
                'package_minute_human' => (float) ($tenant->package?->price_per_minute_human ?? 0),
                'package_minute_ai' => (float) ($tenant->package?->price_per_minute_ai ?? 0),
                'valid_till' => $tenant->expiry_date?->toDateString(),
                'billing_mode' => $tenant->billing_mode,
                'price_group_video' => $tenant->price_group_video !== null ? (float) $tenant->price_group_video : null,
                'price_recording' => $tenant->price_recording !== null ? (float) $tenant->price_recording : null,
                'general_group_video' => ServicePrices::general(ServicePrices::GROUP_VIDEO),
                'general_recording' => ServicePrices::general(ServicePrices::RECORDING),
                'maintenance_fee' => (float) ($tenant->package->maintenance_fee ?? 0),
                'maintenance_until' => $tenant->maintenance_until?->toDateString(),
            ],
            'transactions' => $tenant->walletTransactions()->latest('id')->paginate(30)->through(fn ($t) => $t->toListArray()),
            'bills' => WalletInvoice::where('tenant_id', $tenant->id)
                ->latest('id')
                ->limit(20)
                ->get()
                ->map(fn ($i) => $i->toListArray()),
            'methods' => WalletInvoice::METHODS,
        ]);
    }

    public function addMoney(Request $request, Tenant $tenant, Wallet $wallet): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'not_in:0', 'between:-1000000,1000000'],
            'note' => ['required', 'string', 'max:200'], // e.g. "UPI ref 4512…" or "wrong entry on 12 Nov"
        ]);
        $amount = round((float) $data['amount'], 2);

        $amount > 0
            ? $wallet->credit($tenant, $amount, $data['note'], $request->user()->id)
            : $wallet->adjust($tenant, $amount, $data['note'], $request->user()->id);
        MasterAuditLog::record('wallet_change', $tenant->id, "₹$amount · {$data['note']}");
        if ($amount > 0) {
            $tenant->run(fn () => app(AgentBilling::class)->releaseHolds());
        }

        return back()->with('success', __('Wallet updated.'));
    }

    /** ₹ per talk minute for this Admin only — human-agent calls and AI-agent calls (empty = the package's price). */
    public function minuteRates(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'minute_rate_human' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'minute_rate_ai' => ['nullable', 'numeric', 'min:0', 'max:1000'],
        ]);
        $tenant->update([
            'minute_rate_human' => $data['minute_rate_human'] ?? null,
            'minute_rate_ai' => $data['minute_rate_ai'] ?? null,
        ]);
        MasterAuditLog::record(
            'minute_rates',
            $tenant->id,
            'human '.($data['minute_rate_human'] ?? 'package').' · AI '.($data['minute_rate_ai'] ?? 'package'),
        );

        return back()->with('success', __('Saved.'));
    }

    /** wallet = agents' months by themselves from the wallet; invoice = the Admin renews the plan for some months from the wallet. */
    public function billingMode(Request $request, Tenant $tenant, BillingMode $mode): RedirectResponse
    {
        $data = $request->validate(['billing_mode' => ['required', 'in:wallet,invoice']]);
        $mode->set($tenant, $data['billing_mode']);

        return back()->with('success', __('Saved.'));
    }

    /** Yearly maintenance is paid till this day (an earlier arrangement, or more time for an Admin). */
    public function maintenance(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate(['maintenance_until' => ['nullable', 'date_format:Y-m-d']]);
        $tenant->update(['maintenance_until' => $data['maintenance_until'] ?? null]);
        MasterAuditLog::record('maintenance_until', $tenant->id, $data['maintenance_until'] ?? 'empty');

        return back()->with('success', __('Saved.'));
    }

    public function videoSettings(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'video_enabled' => ['required', 'boolean'],
            'video_rate_per_minute' => ['required', 'numeric', 'min:0', 'max:1000'],
        ]);
        $tenant->update($data);
        MasterAuditLog::record(
            'video_settings',
            $tenant->id,
            ($data['video_enabled'] ? 'on' : 'off')." · ₹{$data['video_rate_per_minute']}/min",
        );

        return back()->with('success', __('Saved.'));
    }
}
