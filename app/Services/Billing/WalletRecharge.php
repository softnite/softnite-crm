<?php

namespace App\Services\Billing;

use App\Mail\SoftniteBill;
use App\Models\Central\Package;
use App\Models\Central\PlatformSetting;
use App\Models\Central\Tenant;
use App\Models\Central\WalletInvoice;
use App\Models\User;
use App\Support\FinancialYear;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * Softnite's GST bills to an Admin — the same flow as the Softnite ERP (VMS wallet + package renewal):
 *   wallet recharge  create()        → when paid, ₹X into the wallet
 *   yearly maintenance  YearlyMaintenance → when paid, one more year
 *   package renewal (only by the Master Admin)  createRenewal() → when paid, "valid till" moves forward by the months on the bill
 * Common steps:
 *
 *   create()        Admin asks for ₹X → Softnite's GST bill (unpaid): taxable ₹X + GST (always added on top)
 *   paymentLink()   a Razorpay payment link for the bill total (the page also shows it as a QR)
 *   checkLink()     "I have paid" / the page asking every few seconds: is the link paid at Razorpay?
 *   markPaid()      bill paid → ₹X into the wallet. Once only (the bill row is locked and marked paid)
 *   cancel()        an unpaid bill is cancelled (its link stops working)
 *   pdf()           the bill as a PDF
 *
 * Seller details, invoice prefix, SAC and GST rate come from Master Admin → Billing settings.
 */
class WalletRecharge
{
    public function __construct(
        private SoftniteRazorpay $razorpay,
        private Wallet $wallet,
        private NumberFees $numberFees,
        private BillingMode $billingMode,
    ) {}

    public static function settings(): array
    {
        return [
            'seller_name' => PlatformSetting::get('seller_name', 'Softnite'),
            'seller_gstin' => PlatformSetting::get('seller_gstin'),
            'seller_address' => PlatformSetting::get('seller_address'),
            'seller_state' => PlatformSetting::get('seller_state'),
            'seller_email' => PlatformSetting::get('seller_email'),
            'seller_phone' => PlatformSetting::get('seller_phone'),
            'invoice_prefix' => PlatformSetting::get('invoice_prefix', 'SNC'),
            'sac_code' => PlatformSetting::get('sac_code', '998314'),
            'gst_rate' => (float) PlatformSetting::get('gst_rate', 18),
            'min' => (float) PlatformSetting::get('recharge_min', 100),
            'max' => (float) PlatformSetting::get('recharge_max', 200000),
            'due_days' => (int) PlatformSetting::get('due_days', 7),
        ];
    }

    /** GST always on top: the wallet gets exactly the amount. Same state as Softnite → CGST + SGST, else IGST. */
    public static function calculate(float $amount, ?string $buyerState): array
    {
        $s = self::settings();
        $taxable = round($amount, 2);
        $gst = round(($taxable * $s['gst_rate']) / 100, 2);
        $intra = $s['seller_state'] && $buyerState && strcasecmp($s['seller_state'], $buyerState) === 0;
        $cgst = $intra ? round($gst / 2, 2) : 0;

        return [
            'taxable' => $taxable,
            'gst_rate' => $s['gst_rate'],
            'cgst' => $cgst,
            'sgst' => $intra ? round($gst - $cgst, 2) : 0,
            'igst' => $intra ? 0 : $gst,
            'total' => round($taxable + $gst, 2),
        ];
    }

    public function create(Tenant $tenant, float $amount, ?string $askedBy = null): WalletInvoice
    {
        $s = self::settings();

        return DB::connection((new WalletInvoice)->getConnectionName())->transaction(function () use (
            $tenant,
            $amount,
            $s,
            $askedBy,
        ) {
            // Next number in this financial year: SNC/26-27/0001, 0002 … (locked so two bills never share a number)
            $prefix = $s['invoice_prefix'].'/'.FinancialYear::label().'/';
            $last = WalletInvoice::where('invoice_no', 'like', $prefix.'%')
                ->lockForUpdate()
                ->orderByDesc('id')
                ->value('invoice_no');
            $seq = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

            return WalletInvoice::create([
                'tenant_id' => $tenant->id,
                'invoice_no' => $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
                'invoice_date' => today(),
                'due_date' => today()->addDays($s['due_days']),
                'status' => WalletInvoice::UNPAID,
                'company_name' => $tenant->billing_name ?: $tenant->company_name,
                'gstin' => $tenant->billing_gstin,
                'address' => trim(implode(', ', array_filter([$tenant->billing_address, $tenant->billing_pincode]))) ?: null,
                'state' => $tenant->billing_state,
                'email' => $tenant->email,
                'mobile' => $tenant->mobile,
                ...self::calculate($amount, $tenant->billing_state),
                'notes' => 'Softnite CRM wallet recharge',
                'asked_by' => $askedBy,
            ]);
        });
    }

    /** Active human and AI agents of an Admin (counted in its own database). @return array{human: int, ai: int} */
    public static function agentCounts(Tenant $tenant): array
    {
        return $tenant->run(
            fn () => [
                'human' => User::where('role', User::AGENT)->where('is_active', true)->where('agent_kind', '!=', 'ai')->count(),
                'ai' => User::where('role', User::AGENT)->where('is_active', true)->where('agent_kind', 'ai')->count(),
            ],
        );
    }

    /**
     * Renewal price per month = human agents × price per human agent + AI agents × price per AI agent,
     * times the months; plus the numbers above the plan (NumberFees).
     * Agents = the Admin's active agents (at least 1 human), unless given. $planAmount replaces the agents' price.
     *
     * @return array{seats: int, ai_seats: int, months: int, lines: list<array{label: string, detail: string, amount: float}>, amount: float}
     */
    public function renewalQuote(
        Tenant $tenant,
        Package $package,
        int $months,
        ?int $seats = null,
        ?int $aiSeats = null,
        ?float $planAmount = null,
    ): array {
        if ($seats === null || $aiSeats === null) {
            $counts = self::agentCounts($tenant);
            $seats ??= max(1, $counts['human']);
            $aiSeats ??= $counts['ai'];
        }
        $perMonth = $seats * (float) $package->price_per_agent + $aiSeats * (float) $package->price_per_ai_agent;

        $lines = [
            [
                'label' => "Softnite CRM — {$package->name} package",
                'detail' => "$seats human".($aiSeats ? " + $aiSeats AI" : '')." agents × $months month(s)",
                'amount' => round($planAmount ?? $perMonth * $months, 2),
            ],
            ...$this->numberFees->lines($tenant, $package, $months),
        ];

        return [
            'seats' => $seats,
            'ai_seats' => $aiSeats,
            'months' => $months,
            'lines' => $lines,
            'amount' => round(array_sum(array_column($lines, 'amount')), 2),
        ];
    }

    /** The months a renewal covers: from the day after "valid till" (or from today when already expired). */
    public static function nextPeriod(Tenant $tenant, int $months): array
    {
        $from = $tenant->expiry_date && $tenant->expiry_date->gte(today()) ? $tenant->expiry_date->copy()->addDay() : today();

        return [$from, $from->copy()->addMonthsNoOverflow($months)->subDay()];
    }

    /** $amount = the plan's price typed by the Master Admin (numbers above the plan are added to it). */
    public function createRenewal(
        Tenant $tenant,
        Package $package,
        int $months,
        ?int $seats = null,
        ?float $amount = null,
        ?string $askedBy = null,
        ?int $aiSeats = null,
    ): WalletInvoice {
        $quote = $this->renewalQuote($tenant, $package, $months, $seats, $aiSeats, $amount);
        [$from, $to] = self::nextPeriod($tenant, $months);
        $invoice = $this->create($tenant, $quote['amount'], $askedBy);
        $invoice->update([
            'kind' => WalletInvoice::KIND_RENEWAL,
            'package_id' => $package->id,
            'package_name' => $package->name,
            'months' => $months,
            'seats' => $quote['seats'],
            'ai_seats' => $quote['ai_seats'],
            'period_from' => $from,
            'period_to' => $to,
            'lines' => $quote['lines'],
            'notes' => null, // the lines say it all
        ]);

        return $invoice->fresh();
    }

    /** Creates (or replaces) the Razorpay payment link for an unpaid bill. */
    public function paymentLink(WalletInvoice $invoice): WalletInvoice
    {
        if ($invoice->status !== WalletInvoice::UNPAID) {
            throw new RuntimeException('Only unpaid bills can get a payment link.');
        }
        if ($invoice->razorpay_link_id) {
            rescue(fn () => $this->razorpay->cancelLink($invoice->razorpay_link_id), report: false);
        }
        $attempt = $invoice->updated_at?->timestamp ?? time();
        $link = $this->razorpay->createLink([
            'amount' => (int) round((float) $invoice->total * 100),
            'currency' => 'INR',
            'accept_partial' => false,
            'description' => "{$invoice->invoice_no} · Softnite CRM: {$invoice->what()}",
            'reference_id' => mb_substr($invoice->invoice_no.'-'.$attempt, 0, 40), // must be unique per link
            'expire_by' => now()->addDays(7)->timestamp,
            'customer' => array_filter([
                'name' => $invoice->company_name,
                'email' => $invoice->email,
                'contact' => $invoice->mobile,
            ]),
            'notify' => ['sms' => false, 'email' => false],
            'notes' => [
                'wallet_invoice_id' => (string) $invoice->id,
                'invoice_no' => $invoice->invoice_no,
                'admin' => $invoice->tenant_id,
            ],
            'callback_url' => url($invoice->kind === WalletInvoice::KIND_WALLET ? '/admin/wallet' : '/admin/plan'),
            'callback_method' => 'get',
        ]);
        $invoice->update(['razorpay_link_id' => $link['id'] ?? null, 'razorpay_link_url' => $link['short_url'] ?? null]);

        return $invoice;
    }

    /** Asks Razorpay whether the link was paid (when the webhook has not come yet). */
    public function checkLink(WalletInvoice $invoice): bool
    {
        if (! $invoice->razorpay_link_id || $invoice->status !== WalletInvoice::UNPAID) {
            return false;
        }
        $link = $this->razorpay->fetchLink($invoice->razorpay_link_id);
        if (($link['status'] ?? null) !== 'paid') {
            return false;
        }
        $payment = collect($link['payments'] ?? [])->firstWhere('status', 'captured') ?? ($link['payments'][0] ?? []);
        $this->markPaid(
            $invoice,
            'razorpay',
            $payment['payment_id'] ?? null,
            isset($payment['created_at']) ? Carbon::createFromTimestamp($payment['created_at']) : now(),
            $payment['payment_id'] ?? null,
        );

        return true;
    }

    /** Bill paid → its taxable amount into the wallet. Safe to call twice (webhook + check): money is added once. */
    public function markPaid(
        WalletInvoice $invoice,
        string $method,
        ?string $reference,
        ?Carbon $paidAt = null,
        ?string $razorpayPaymentId = null,
    ): WalletInvoice {
        $paid = DB::connection($invoice->getConnectionName())->transaction(function () use (
            $invoice,
            $method,
            $reference,
            $paidAt,
            $razorpayPaymentId,
        ) {
            $invoice = WalletInvoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($invoice->status === WalletInvoice::PAID) {
                return $invoice;
            }
            if ($invoice->status === WalletInvoice::CANCELLED) {
                throw new RuntimeException('This bill was cancelled.');
            }
            $invoice->update([
                'status' => WalletInvoice::PAID,
                'payment_method' => $method,
                'payment_reference' => $reference,
                'razorpay_payment_id' => $razorpayPaymentId ?? $invoice->razorpay_payment_id,
                'paid_at' => $paidAt ?? now(),
            ]);
            if ($invoice->isMaintenance()) {
                $tenant = Tenant::findOrFail($invoice->tenant_id);
                [$from, $to] = YearlyMaintenance::nextYear($tenant);
                $tenant->update(['maintenance_until' => $to]);
                $invoice->update(['period_from' => $from, 'period_to' => $to]);
            } elseif ($invoice->isRenewal()) {
                // Period worked out again at payment time (the Admin may have renewed meanwhile).
                $tenant = Tenant::findOrFail($invoice->tenant_id);
                [$from, $to] = self::nextPeriod($tenant, (int) $invoice->months);
                $tenant->update(['expiry_date' => $to] + ($invoice->package_id ? ['package_id' => $invoice->package_id] : []));
                $invoice->update(['period_from' => $from, 'period_to' => $to]);
                $this->billingMode->set($tenant, BillingMode::INVOICE);
            } else {
                $this->wallet->creditOnce(
                    $invoice->tenant,
                    (float) $invoice->taxable,
                    'recharge',
                    $invoice->invoice_no,
                    'Bill '.
                        $invoice->invoice_no.
                        ' paid by '.
                        (WalletInvoice::METHODS[$method] ?? $method).
                        ($reference ? " ($reference)" : ''),
                );
            }

            return $invoice;
        });
        // Money came in: agents waiting for their month can start again.
        if ($paid->kind === WalletInvoice::KIND_WALLET && $paid->wasChanged('status')) {
            Tenant::find($paid->tenant_id)?->run(fn () => app(AgentBilling::class)->releaseHolds());
        }

        return $paid;
    }

    public function cancel(WalletInvoice $invoice, ?string $reason): void
    {
        if ($invoice->status !== WalletInvoice::UNPAID) {
            throw new RuntimeException('Only unpaid bills can be cancelled.');
        }
        if ($invoice->razorpay_link_id) {
            rescue(fn () => $this->razorpay->cancelLink($invoice->razorpay_link_id), report: false);
        }
        $invoice->update([
            'status' => WalletInvoice::CANCELLED,
            'notes' => mb_substr(trim($invoice->notes."\nCancelled: ".($reason ?: '—')), 0, 500),
        ]);
    }

    /** Emails the bill (PDF + Pay button). Returns the address it went to. */
    public function email(WalletInvoice $invoice, ?string $to = null): string
    {
        $to = $to ?: $invoice->email;
        if (! $to) {
            throw new RuntimeException('This Admin has no email address.');
        }
        Mail::to($to)->send(new SoftniteBill($invoice, self::settings()['seller_name'], $this->pdf($invoice)));
        $invoice->update(['emailed_at' => now()]);

        return $to;
    }

    public function pdf(WalletInvoice $invoice): string
    {
        $options = new Options;
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view('pdf.wallet-invoice', ['inv' => $invoice, 'seller' => self::settings()])->render());
        $dompdf->setPaper('A4');
        $dompdf->render();

        return $dompdf->output();
    }
}
