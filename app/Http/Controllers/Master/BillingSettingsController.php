<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Integrations\ZohoBooks;
use App\Models\Central\MasterAuditLog;
use App\Models\Central\PlatformSetting;
use App\Services\Billing\SoftniteRazorpay;
use App\Services\Billing\SoftniteZoho;
use App\Services\Billing\WalletRecharge;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Master Admin → Billing → Settings: Softnite's seller details, Razorpay and Zoho Books. */
class BillingSettingsController extends Controller
{
    private const SECRETS = [
        'razorpay_key_secret',
        'razorpay_webhook_secret',
        'zoho_client_secret',
        'zoho_refresh_token',
        'zoho_grant_code',
    ];

    private const FIELDS = [
        'seller_name',
        'seller_gstin',
        'seller_address',
        'seller_state',
        'seller_email',
        'seller_phone',
        'invoice_prefix',
        'sac_code',
        'gst_rate',
        'due_days',
        'recharge_min',
        'recharge_max',
        'razorpay_key_id',
        'zoho_enabled',
        'zoho_data_center',
        'zoho_organization_id',
        'zoho_client_id',
    ];

    public function show(): Response
    {
        return Inertia::render('master/billing/Settings', [
            'settings' => WalletRecharge::settings() + [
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
        ]);
    }

    public function save(Request $request): RedirectResponse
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
            'due_days' => ['required', 'integer', 'min:0', 'max:90'],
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
        $data['seller_gstin'] = empty($data['seller_gstin']) ? null : strtoupper($data['seller_gstin']);
        foreach (self::FIELDS as $key) {
            PlatformSetting::put($key, $data[$key] ?? null);
        }
        foreach (self::SECRETS as $key) {
            if (filled($data[$key] ?? null)) {
                // empty box = keep the saved one
                PlatformSetting::put($key, $data[$key], secret: true);
            }
        }
        MasterAuditLog::record('billing_settings', null, 'Billing settings saved');

        return back()->with('success', __('Saved.'));
    }

    public function testRazorpay(SoftniteRazorpay $razorpay): RedirectResponse
    {
        return $this->report(fn () => $razorpay->test());
    }

    public function testZoho(SoftniteZoho $zoho): RedirectResponse
    {
        return $this->report(fn () => $zoho->test());
    }

    /** Send every bill that is not in Zoho Books yet, now (it also runs by itself every 10 minutes). */
    public function syncZoho(SoftniteZoho $zoho): RedirectResponse
    {
        return $this->report(function () use ($zoho) {
            [$count, $errors] = $zoho->syncPending();

            return [! $errors, "Zoho: {$count['ok']} sent, {$count['failed']} failed.".($errors ? ' '.$errors[0] : '')];
        });
    }

    /** @param callable(): array{0: bool, 1: string} $check */
    private function report(callable $check): RedirectResponse
    {
        try {
            [$ok, $message] = $check();
        } catch (\Throwable $e) {
            [$ok, $message] = [false, $e->getMessage()];
        }

        return back()->with($ok ? 'success' : 'error', $message);
    }
}
