<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Central\Tenant;
use App\Models\Central\WalletInvoice;
use App\Services\Billing\SoftniteRazorpay;
use App\Services\Billing\WalletRecharge;
use App\Support\Qr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Admin: the wallet (same flow as the Softnite ERP VMS wallet).
 *   Recharge   → Softnite's GST bill (₹X + GST) + Razorpay payment link, shown with a QR to scan.
 *   Paid       → Razorpay's webhook, the "I have paid" button, or this page asking every few seconds:
 *                the bill becomes paid and ₹X goes into the wallet.
 *   Also: billing details for the bill (name / GSTIN / address / state), low-balance alert amount, bill PDFs.
 */
class WalletController extends Controller
{
    public function index(): Response
    {
        $tenant = $this->tenant();
        $s = WalletRecharge::settings();
        $open = WalletInvoice::where('tenant_id', $tenant->id)->where('status', WalletInvoice::UNPAID)
            ->whereNotNull('razorpay_link_url')->latest('id')->first();

        return Inertia::render('admin/Wallet', [
            'balance' => (float) $tenant->wallet_balance,
            'alertAmount' => (float) $tenant->wallet_alert_amount,
            'videoEnabled' => (bool) $tenant->video_enabled,
            'videoRate' => (float) $tenant->video_rate_per_minute,
            'pending' => $open ? [
                'id' => $open->id, 'no' => $open->invoice_no, 'amount' => (float) $open->taxable, 'total' => (float) $open->total,
                'url' => $open->razorpay_link_url, 'qr' => Qr::svg($open->razorpay_link_url, 220),
            ] : null,
            'transactions' => $tenant->walletTransactions()->latest('id')->paginate(30)->through(fn ($t) => $t->toListArray()),
            'invoices' => WalletInvoice::where('tenant_id', $tenant->id)->latest('id')->limit(20)->get()->map(fn ($i) => $i->toListArray()),
            'online' => SoftniteRazorpay::configured(),
            'gst' => $s['gst_rate'],
            'limits' => ['min' => $s['min'], 'max' => $s['max']],
            'billing' => [
                'name' => $tenant->billing_name ?: $tenant->company_name,
                'gstin' => $tenant->billing_gstin,
                'address' => $tenant->billing_address,
                'state' => $tenant->billing_state,
            ],
            'states' => array_values(config('crm.gst_states')),
        ]);
    }

    /** Makes the recharge bill + Razorpay link. One unpaid recharge at a time: an older one is cancelled. */
    public function recharge(Request $request, WalletRecharge $billing): RedirectResponse
    {
        abort_unless(SoftniteRazorpay::configured(), 422, __('Online recharge is not set up yet — contact Softnite.'));
        $s = WalletRecharge::settings();
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:'.$s['min'], 'max:'.$s['max']]]);
        $tenant = $this->tenant();

        foreach (WalletInvoice::where('tenant_id', $tenant->id)->where('status', WalletInvoice::UNPAID)->get() as $old) {
            rescue(fn () => $billing->cancel($old, 'Replaced by a new recharge'), report: false);
        }
        $invoice = $billing->create($tenant, round((float) $data['amount'], 2), $request->user()->name);
        try {
            $billing->paymentLink($invoice);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', __('Could not open Razorpay right now — try again in a minute.'));
        }

        return back()->with('success', __('Recharge bill :no is ready — scan the QR or press Pay now.', ['no' => $invoice->invoice_no]));
    }

    /** "I have paid" — asks Razorpay now instead of waiting for the webhook. */
    public function check(WalletRecharge $billing, WalletInvoice $invoice): RedirectResponse
    {
        $this->own($invoice);
        $paid = rescue(fn () => $billing->checkLink($invoice), false);

        return $paid
            ? back()->with('success', __('Payment received — the wallet is recharged.'))
            : back()->with('error', __('Razorpay has not confirmed this payment yet. It is added by itself within a few minutes of paying.'));
    }

    /** Asked every few seconds by the page while a recharge waits. */
    public function status(WalletRecharge $billing, WalletInvoice $invoice): JsonResponse
    {
        $this->own($invoice);
        $paid = $invoice->status === WalletInvoice::PAID || rescue(fn () => $billing->checkLink($invoice), false, false);

        return response()->json(['paid' => (bool) $paid, 'balance' => (float) $this->tenant()->wallet_balance]);
    }

    public function pdf(WalletRecharge $billing, WalletInvoice $invoice): HttpResponse
    {
        $this->own($invoice);

        return response($billing->pdf($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.str_replace('/', '-', $invoice->invoice_no).'.pdf"',
        ]);
    }

    /** Name / GSTIN / address / state printed on Softnite's bills (state decides CGST+SGST or IGST). */
    public function billingDetails(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'gstin' => ['nullable', 'string', 'size:15', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/'],
            'address' => ['nullable', 'string', 'max:300'],
            'state' => ['required', Rule::in(array_values(config('crm.gst_states')))],
        ]);
        $gstin = $data['gstin'] ? strtoupper($data['gstin']) : null;
        // The first 2 digits of a GSTIN are the state code — they must match the state chosen.
        if ($gstin && (config('crm.gst_states')[substr($gstin, 0, 2)] ?? null) !== $data['state']) {
            return back()->withErrors(['gstin' => __('This GSTIN belongs to another state.')]);
        }
        $this->tenant()->update(['billing_name' => $data['name'], 'billing_gstin' => $gstin, 'billing_address' => $data['address'], 'billing_state' => $data['state']]);

        return back()->with('success', __('Billing details saved.'));
    }

    /** Below this balance the Admin sees a "low balance" strip. */
    public function alertAmount(Request $request): RedirectResponse
    {
        $data = $request->validate(['alert_amount' => ['required', 'numeric', 'min:0', 'max:1000000']]);
        $this->tenant()->update(['wallet_alert_amount' => round((float) $data['alert_amount'], 2)]);

        return back()->with('success', __('Saved.'));
    }

    private function tenant(): Tenant
    {
        return Tenant::findOrFail(tenant('id'));
    }

    private function own(WalletInvoice $invoice): void
    {
        abort_unless($invoice->tenant_id === tenant('id'), 404);
    }
}
