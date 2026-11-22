<?php

namespace App\Services\Billing;

use App\Integrations\ZohoBooks;
use App\Models\Central\PlatformSetting;
use App\Models\Central\WalletInvoice;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Softnite's own GST bills (wallet recharges + renewals) → Softnite's own Zoho Books (same as the Softnite ERP).
 * Keys live in Master Admin → Billing (secrets encrypted). One Zoho invoice per bill, same number (never twice);
 * when the bill is paid a customer payment is recorded against it; a cancelled bill already sent is voided in Zoho.
 * Only paid or unpaid bills are sent — wallet deductions are not bills (GST was already billed on the recharge).
 * Runs every 10 minutes (php artisan billing:zoho) and from the "Send to Zoho now" button.
 */
class SoftniteZoho
{
    private ?ZohoBooks $z = null;

    private array $taxes = [];

    private array $contacts = [];

    public static function settings(): array
    {
        return [
            'enabled' => PlatformSetting::get('zoho_enabled', '0') === '1',
            'data_center' => (string) PlatformSetting::get('zoho_data_center', 'in'),
            'organization_id' => (string) PlatformSetting::get('zoho_organization_id', ''),
            'client_id' => (string) PlatformSetting::get('zoho_client_id', ''),
        ];
    }

    public static function configured(): bool
    {
        $s = self::settings();

        return $s['enabled'] &&
            $s['client_id'] !== '' &&
            $s['organization_id'] !== '' &&
            filled(PlatformSetting::get('zoho_client_secret')) &&
            (filled(PlatformSetting::get('zoho_refresh_token')) || filled(PlatformSetting::get('zoho_grant_code')));
    }

    private function z(): ZohoBooks
    {
        if ($this->z) {
            return $this->z;
        }
        if (! self::configured()) {
            throw new RuntimeException('Softnite Zoho Books is not set up (Master → Billing).');
        }
        $s = self::settings();

        // A used / refused grant code is forgotten either way (it never works twice).
        return $this->z = new ZohoBooks(
            [
                'data_center' => $s['data_center'],
                'organization_id' => $s['organization_id'],
                'client_id' => $s['client_id'],
                'client_secret' => PlatformSetting::get('zoho_client_secret'),
                'refresh_token' => PlatformSetting::get('zoho_refresh_token'),
                'grant_code' => PlatformSetting::get('zoho_grant_code'),
            ],
            'zoho:token:softnite-crm',
            function (?string $refresh) {
                if ($refresh) {
                    PlatformSetting::put('zoho_refresh_token', $refresh, secret: true);
                }
                PlatformSetting::put('zoho_grant_code', null, secret: true);
            },
        );
    }

    /** Read-only check of the keys: [ok, message]. */
    public function test(): array
    {
        $taxes = $this->z()->get('settings/taxes')['taxes'] ?? [];

        return [true, 'Zoho Books connected — '.count($taxes).' tax rate(s) found.'];
    }

    /** Everything not yet in Zoho (last 120 days): new bills, payments, voids. @return array{0: array, 1: string[]} */
    public function syncPending(int $limit = 50): array
    {
        $since = now()->subDays(120)->toDateString();
        $todo = WalletInvoice::whereDate('invoice_date', '>=', $since)
            ->where(
                fn ($q) => $q
                    ->where(
                        fn ($w) => $w
                            ->where('status', '!=', WalletInvoice::CANCELLED)
                            ->where(fn ($x) => $x->whereNull('zoho_invoice_id')->orWhere('zoho_status', 'failed')),
                    )
                    ->orWhere(
                        fn ($w) => $w
                            ->where('status', WalletInvoice::PAID)
                            ->whereNotNull('zoho_invoice_id')
                            ->whereNull('zoho_payment_id'),
                    )
                    ->orWhere(
                        fn ($w) => $w
                            ->where('status', WalletInvoice::CANCELLED)
                            ->whereNotNull('zoho_invoice_id')
                            ->where('zoho_status', '!=', 'void'),
                    ),
            )
            ->orderBy('id')
            ->limit($limit)
            ->get();
        $c = ['ok' => 0, 'failed' => 0];
        $errors = [];
        foreach ($todo as $inv) {
            [$ok, $msg] = $this->sync($inv);
            $c[$ok ? 'ok' : 'failed']++;
            if (! $ok) {
                $errors[] = $msg;
            }
        }

        return [$c, $errors];
    }

    /** One bill: create (or find) in Zoho, then payment / void as needed. @return array{0: bool, 1: string} */
    public function sync(WalletInvoice $inv): array
    {
        try {
            if ($inv->status === WalletInvoice::CANCELLED) {
                if ($inv->zoho_invoice_id && $inv->zoho_status !== 'void') {
                    $this->z()->post("invoices/{$inv->zoho_invoice_id}/status/void", []);
                    $this->mark($inv, ['zoho_status' => 'void']);
                }

                return [true, "{$inv->invoice_no}: cancelled"];
            }

            if (! $inv->zoho_invoice_id) {
                $found = $this->z()->get('invoices', ['invoice_number' => $inv->invoice_no])['invoices'][0]['invoice_id'] ?? null;
                $id =
                    $found ?:
                    $this->z()->post('invoices', $this->body($inv), ['ignore_auto_number_generation' => 'true'])['invoice'][
                            'invoice_id'
                        ] ?? null;
                if (! $id) {
                    throw new RuntimeException('Zoho did not return an invoice id.');
                }
                $this->mark($inv, ['zoho_invoice_id' => (string) $id, 'zoho_status' => 'sent']);
                if (! $found) {
                    // Zoho keeps new invoices as Draft — mark it sent so a payment can be recorded against it.
                    rescue(fn () => $this->z()->post("invoices/$id/status/sent", []), report: false);
                }
            }

            if ($inv->status === WalletInvoice::PAID && ! $inv->zoho_payment_id) {
                $mode = match ($inv->payment_method) {
                    'cash' => 'cash',
                    'cheque' => 'check',
                    default => 'banktransfer',
                };
                $pay = $this->z()->post('customerpayments', [
                    'customer_id' => $this->contact($inv),
                    'payment_mode' => $mode,
                    'amount' => (float) $inv->total,
                    'date' => ($inv->paid_at ?? now())->toDateString(),
                    'reference_number' => Str::limit(
                        (string) ($inv->razorpay_payment_id ?: $inv->payment_reference ?: $inv->invoice_no),
                        50,
                        '',
                    ),
                    'description' => 'Softnite CRM — '.(WalletInvoice::METHODS[$inv->payment_method] ?? $inv->payment_method),
                    'invoices' => [['invoice_id' => $inv->zoho_invoice_id, 'amount_applied' => (float) $inv->total]],
                ]);
                $this->mark($inv, [
                    'zoho_payment_id' => (string) ($pay['payment']['payment_id'] ?? 'recorded'),
                    'zoho_status' => 'paid',
                ]);
            }

            return [true, "{$inv->invoice_no}: in Zoho Books"];
        } catch (\Throwable $e) {
            $this->mark($inv, [
                'zoho_status' => $inv->zoho_invoice_id ? $inv->zoho_status : 'failed',
                'zoho_error' => mb_substr($e->getMessage(), 0, 300),
            ]);

            return [false, "{$inv->invoice_no}: ".mb_substr($e->getMessage(), 0, 160)];
        }
    }

    private function mark(WalletInvoice $inv, array $fields): void
    {
        $inv->forceFill([...$fields, 'zoho_error' => $fields['zoho_error'] ?? null, 'zoho_at' => now()])->save();
    }

    private function body(WalletInvoice $inv): array
    {
        $s = WalletRecharge::settings();
        $igst = (float) $inv->igst > 0;
        $taxId = (float) $inv->gst_rate > 0 ? $this->taxId((float) $inv->gst_rate, $igst) : null;
        $period = $inv->period_from ? " · {$inv->period_from?->format('d M Y')} to {$inv->period_to?->format('d M Y')}" : '';

        return [
            'customer_id' => $this->contact($inv),
            'invoice_number' => $inv->invoice_no,
            'date' => $inv->invoice_date->toDateString(),
            'reference_number' => 'Softnite CRM '.$inv->tenant_id,
            'place_of_supply' => $this->stateCode($inv->state),
            'gst_treatment' => $inv->gstin ? 'business_gst' : 'business_none',
            ...$inv->gstin ? ['gst_no' => strtoupper($inv->gstin)] : [],
            'is_inclusive_tax' => false,
            'line_items' => array_map(
                fn (array $line) => [
                    'name' => mb_substr($line['label'], 0, 100),
                    'description' => mb_substr($line['detail'].$period, 0, 2000),
                    'hsn_or_sac' => $s['sac_code'],
                    'quantity' => 1,
                    'rate' => (float) $line['amount'],
                    'tax_id' => $taxId,
                ],
                $inv->billLines(),
            ),
            'notes' => $inv->notes,
        ];
    }

    /** Zoho customer for the Admin: by GSTIN, else exact name, else created. */
    private function contact(WalletInvoice $inv): string
    {
        $key = strtolower($inv->gstin ?: $inv->company_name);
        if (isset($this->contacts[$key])) {
            return $this->contacts[$key];
        }
        $list =
            $this->z()->get(
                'contacts',
                array_filter([
                    'contact_name' => $inv->gstin ? null : $inv->company_name,
                    'gst_no' => $inv->gstin,
                    'contact_type' => 'customer',
                ]),
            )['contacts'] ?? [];
        $id =
            collect($list)->first(fn ($c) => $inv->gstin ? true : strcasecmp($c['contact_name'] ?? '', $inv->company_name) === 0)[
                'contact_id'
            ] ?? null;
        $id ??=
            $this->z()->post(
                'contacts',
                array_filter([
                    'contact_name' => $inv->company_name,
                    'contact_type' => 'customer',
                    'gst_treatment' => $inv->gstin ? 'business_gst' : 'business_none',
                    'gst_no' => $inv->gstin ? strtoupper($inv->gstin) : null,
                    'place_of_contact' => $this->stateCode($inv->state),
                    'email' => $inv->email,
                    'mobile' => $inv->mobile,
                ]),
            )['contact']['contact_id'] ?? null;
        if (! $id) {
            throw new RuntimeException("Could not find or create the Zoho customer \"{$inv->company_name}\".");
        }

        return $this->contacts[$key] = (string) $id;
    }

    private function taxId(float $rate, bool $igst): string
    {
        $this->taxes = $this->taxes ?: $this->z()->get('settings/taxes')['taxes'] ?? [];
        $match = collect($this->taxes)->first(function ($t) use ($rate, $igst) {
            $isGroup = (bool) ($t['is_tax_group'] ?? false) || strtolower((string) ($t['tax_type'] ?? '')) === 'tax_group';
            $kind = strtolower((string) ($t['tax_specific_type'] ?? ''));

            return abs((float) ($t['tax_percentage'] ?? -1) - $rate) < 0.01 &&
                ($igst
                    ? $kind === 'igst' || (! $isGroup && str_contains(strtolower((string) ($t['tax_name'] ?? '')), 'igst'))
                    : $isGroup);
        });

        return (string) ($match['tax_id'] ??
            throw new RuntimeException(
                ($igst ? 'IGST' : 'GST group').' '.$rate.'% is not set up in Zoho Books (Settings → Taxes).',
            ));
    }

    private function stateCode(?string $state): ?string
    {
        $codes = [
            'Andaman and Nicobar Islands' => 'AN',
            'Andhra Pradesh' => 'AP',
            'Arunachal Pradesh' => 'AR',
            'Assam' => 'AS',
            'Bihar' => 'BR',
            'Chandigarh' => 'CH',
            'Chhattisgarh' => 'CG',
            'Dadra and Nagar Haveli and Daman and Diu' => 'DN',
            'Delhi' => 'DL',
            'Goa' => 'GA',
            'Gujarat' => 'GJ',
            'Haryana' => 'HR',
            'Himachal Pradesh' => 'HP',
            'Jammu and Kashmir' => 'JK',
            'Jharkhand' => 'JH',
            'Karnataka' => 'KA',
            'Kerala' => 'KL',
            'Ladakh' => 'LA',
            'Lakshadweep' => 'LD',
            'Madhya Pradesh' => 'MP',
            'Maharashtra' => 'MH',
            'Manipur' => 'MN',
            'Meghalaya' => 'ML',
            'Mizoram' => 'MZ',
            'Nagaland' => 'NL',
            'Odisha' => 'OD',
            'Puducherry' => 'PY',
            'Punjab' => 'PB',
            'Rajasthan' => 'RJ',
            'Sikkim' => 'SK',
            'Tamil Nadu' => 'TN',
            'Telangana' => 'TS',
            'Tripura' => 'TR',
            'Uttar Pradesh' => 'UP',
            'Uttarakhand' => 'UK',
            'West Bengal' => 'WB',
        ];

        return $codes[$state] ?? null;
    }
}
