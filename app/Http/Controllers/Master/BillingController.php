<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Integrations\ZohoBooks;
use App\Models\Central\MasterAuditLog;
use App\Models\Central\Package;
use App\Models\Central\PlatformSetting;
use App\Models\Central\Tenant;
use App\Models\Central\WalletInvoice;
use App\Services\Billing\SoftniteRazorpay;
use App\Services\Billing\SoftniteZoho;
use App\Services\Billing\WalletRecharge;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Master Admin → Billing: Softnite's seller details and Razorpay keys, and every wallet recharge bill.
 * A bill paid outside Razorpay (bank / UPI / cash) is marked paid here — the money then goes into that wallet.
 */
class BillingController extends Controller
{
    private const SECRETS = ['razorpay_key_secret', 'razorpay_webhook_secret', 'zoho_client_secret', 'zoho_refresh_token', 'zoho_grant_code'];

    private const FIELDS = ['seller_name', 'seller_gstin', 'seller_address', 'seller_state', 'seller_email', 'seller_phone',
        'invoice_prefix', 'sac_code', 'gst_rate', 'recharge_min', 'recharge_max', 'razorpay_key_id',
        'zoho_enabled', 'zoho_data_center', 'zoho_organization_id', 'zoho_client_id'];

    public function index(Request $request): Response
    {
        $s = WalletRecharge::settings();

        return Inertia::render('master/Billing', [
            'settings' => $s + [
                'razorpay_key_id' => PlatformSetting::get('razorpay_key_id'),
                'razorpay_secret_saved' => filled(PlatformSetting::get('razorpay_key_secret')),
                'webhook_secret_saved' => filled(PlatformSetting::get('razorpay_webhook_secret')),
                'mode' => SoftniteRazorpay::mode(),
                'zoho' => SoftniteZoho::settings() + [
                    'secret_saved' => filled(PlatformSetting::get('zoho_client_secret')),
                    'connected' => filled(PlatformSetting::get('zoho_refresh_token')),
                ],
            ],
            'webhookUrl' => url('/hooks/razorpay'),
            'states' => array_values(config('crm.gst_states')),
            'bills' => WalletInvoice::when($request->input('status'), fn ($q, $st) => $q->where('status', $st))
                ->latest('id')->paginate(30)->withQueryString()
                ->through(fn (WalletInvoice $i) => $i->toListArray() + ['admin' => $i->company_name, 'tenant_id' => $i->tenant_id, 'zoho' => $i->zoho_status, 'zoho_error' => $i->zoho_error]),
            'filters' => $request->only('status'),
            'methods' => WalletInvoice::METHODS,
        ]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'seller_name' => ['required', 'string', 'max:150'],
            'seller_gstin' => ['nullable', 'string', 'size:15'],
            'seller_address' => ['nullable', 'string', 'max:300'],
            'seller_state' => ['required', Rule::in(array_values(config('crm.gst_states')))],
            'seller_email' => ['nullable', 'email', 'max:150'],
            'seller_phone' => ['nullable', 'string', 'max:20'],
            'invoice_prefix' => ['required', 'alpha_num:ascii', 'max:8'],
            'sac_code' => ['required', 'string', 'max:10'],
            'gst_rate' => ['required', 'numeric', 'min:0', 'max:28'],
            'recharge_min' => ['required', 'numeric', 'min:1'],
            'recharge_max' => ['required', 'numeric', 'gt:recharge_min'],
            'razorpay_key_id' => ['nullable', 'string', 'max:60', 'regex:/^rzp_(test|live)_/'],
            'razorpay_key_secret' => ['nullable', 'string', 'max:100'],
            'razorpay_webhook_secret' => ['nullable', 'string', 'max:100'],
            'zoho_enabled' => ['boolean'],
            'zoho_data_center' => ['required', Rule::in(array_keys(ZohoBooks::DC))],
            'zoho_organization_id' => ['nullable', 'string', 'max:30'],
            'zoho_client_id' => ['nullable', 'string', 'max:100'],
            'zoho_client_secret' => ['nullable', 'string', 'max:100'],
            'zoho_refresh_token' => ['nullable', 'string', 'max:200'],
            'zoho_grant_code' => ['nullable', 'string', 'max:200'],
        ]);
        $data['zoho_enabled'] = ! empty($data['zoho_enabled']) ? '1' : '0';
        foreach (self::FIELDS as $key) {
            PlatformSetting::put($key, $key === 'seller_gstin' && $data[$key] ? strtoupper($data[$key]) : $data[$key]);
        }
        foreach (self::SECRETS as $key) {
            if (filled($data[$key])) { // empty box = keep the saved one
                PlatformSetting::put($key, $data[$key], secret: true);
            }
        }
        MasterAuditLog::record('billing_settings', null, 'Billing settings saved');

        return back()->with('success', __('Saved.'));
    }

    public function testRazorpay(SoftniteRazorpay $razorpay): RedirectResponse
    {
        try {
            [$ok, $message] = $razorpay->test();
        } catch (RuntimeException $e) {
            [$ok, $message] = [false, $e->getMessage()];
        }

        return back()->with($ok ? 'success' : 'error', $message);
    }

    public function testZoho(SoftniteZoho $zoho): RedirectResponse
    {
        try {
            [$ok, $message] = $zoho->test();
        } catch (\Throwable $e) {
            [$ok, $message] = [false, $e->getMessage()];
        }

        return back()->with($ok ? 'success' : 'error', $message);
    }

    /** Send every bill that is not in Zoho Books yet, now (it also runs by itself every 10 minutes). */
    public function syncZoho(SoftniteZoho $zoho): RedirectResponse
    {
        try {
            [$c, $errors] = $zoho->syncPending();
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with($errors ? 'error' : 'success', "Zoho: {$c['ok']} sent, {$c['failed']} failed.".($errors ? ' '.$errors[0] : ''));
    }

    /** Master makes a recharge bill for an Admin (e.g. they will pay by bank transfer). */
    public function createBill(Request $request, Tenant $tenant, WalletRecharge $billing): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:1', 'max:10000000'], 'with_link' => ['boolean']]);
        $invoice = $billing->create($tenant, round((float) $data['amount'], 2), $request->user()->name.' (Master)');
        if (! empty($data['with_link']) && SoftniteRazorpay::configured()) {
            rescue(fn () => $billing->paymentLink($invoice));
        }
        MasterAuditLog::record('wallet_bill', $tenant->id, "Bill {$invoice->invoice_no} ₹{$invoice->total}");

        return back()->with('success', __('Bill :no made.', ['no' => $invoice->invoice_no]));
    }

    /** Master makes a package renewal bill (price from the package unless an amount is typed). Paid → "valid till" moves on. */
    public function createRenewalBill(Request $request, Tenant $tenant, WalletRecharge $billing): RedirectResponse
    {
        $data = $request->validate([
            'package_id' => ['required', 'exists:packages,id'],
            'months' => ['required', 'integer', 'min:1', 'max:36'],
            'seats' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'ai_seats' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'amount' => ['nullable', 'numeric', 'min:1', 'max:10000000'],
            'with_link' => ['boolean'],
        ]);
        $invoice = $billing->createRenewal($tenant, Package::findOrFail($data['package_id']), (int) $data['months'],
            $data['seats'] ?? null, isset($data['amount']) ? (float) $data['amount'] : null, $request->user()->name.' (Master)', $data['ai_seats'] ?? null);
        if (! empty($data['with_link']) && SoftniteRazorpay::configured()) {
            rescue(fn () => $billing->paymentLink($invoice));
        }
        MasterAuditLog::record('renewal_bill', $tenant->id, "Bill {$invoice->invoice_no} ₹{$invoice->total} · {$invoice->months} month(s)");

        return back()->with('success', __('Bill :no made.', ['no' => $invoice->invoice_no]));
    }

    /** Paid outside Razorpay → bill paid and the money into the wallet. */
    public function markPaid(Request $request, WalletInvoice $invoice, WalletRecharge $billing): RedirectResponse
    {
        $data = $request->validate([
            'method' => ['required', Rule::in(array_keys(WalletInvoice::METHODS))],
            'reference' => ['required', 'string', 'max:100'],
        ]);
        try {
            $billing->markPaid($invoice, $data['method'], $data['reference']);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        MasterAuditLog::record('wallet_bill_paid', $invoice->tenant_id, "{$invoice->invoice_no} paid · {$data['method']} {$data['reference']}");

        return back()->with('success', $invoice->fresh()->isRenewal() ? __('Bill marked paid — the plan is renewed.') : __('Bill marked paid — the wallet is recharged.'));
    }

    public function cancel(Request $request, WalletInvoice $invoice, WalletRecharge $billing): RedirectResponse
    {
        try {
            $billing->cancel($invoice, $request->input('reason'));
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        MasterAuditLog::record('wallet_bill_cancelled', $invoice->tenant_id, $invoice->invoice_no);

        return back()->with('success', __('Bill cancelled.'));
    }

    public function pdf(WalletInvoice $invoice, WalletRecharge $billing): HttpResponse
    {
        return response($billing->pdf($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.str_replace('/', '-', $invoice->invoice_no).'.pdf"',
        ]);
    }
}
