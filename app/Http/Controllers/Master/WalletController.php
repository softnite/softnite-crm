<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Central\MasterAuditLog;
use App\Models\Central\Package;
use App\Models\Central\Tenant;
use App\Models\Central\WalletInvoice;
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
                'valid_till' => $tenant->expiry_date?->toDateString(),
            ],
            'packages' => Package::orderBy('name')->get(['id', 'name', 'price_per_agent', 'max_agents']),
            'transactions' => $tenant->walletTransactions()->latest('id')->paginate(30)->through(fn ($t) => $t->toListArray()),
            'bills' => WalletInvoice::where('tenant_id', $tenant->id)->latest('id')->limit(20)->get()->map(fn ($i) => $i->toListArray()),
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

        return back()->with('success', __('Wallet updated.'));
    }

    public function videoSettings(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'video_enabled' => ['required', 'boolean'],
            'video_rate_per_minute' => ['required', 'numeric', 'min:0', 'max:1000'],
        ]);
        $tenant->update($data);
        MasterAuditLog::record('video_settings', $tenant->id, ($data['video_enabled'] ? 'on' : 'off')." · ₹{$data['video_rate_per_minute']}/min");

        return back()->with('success', __('Saved.'));
    }
}
