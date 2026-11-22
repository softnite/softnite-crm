<?php

namespace App\Http\Controllers\Master;

use App\Exports\ArrayExport;
use App\Http\Controllers\Controller;
use App\Models\Central\MasterAuditLog;
use App\Models\Central\Package;
use App\Models\Central\PhoneNumber;
use App\Models\Central\Tenant;
use App\Models\Central\WalletInvoice;
use App\Services\Billing\SoftniteRazorpay;
use App\Services\Billing\SoftniteZoho;
use App\Services\Billing\WalletRecharge;
use App\Support\FinancialYear;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Master Admin → Billing (same flow as the Softnite ERP):
 *   new bill    search the Admin → its package, price and details fill in → GST bill + Razorpay link (+ email)
 *   one bill    link, check payment, record a payment received, email, Zoho, cancel
 *   paid        a renewal moves "valid till" forward; a recharge goes into the wallet
 */
class BillingController extends Controller
{
    private const FILTERS = ['search', 'status', 'tenant', 'from', 'to'];

    public function __construct(private WalletRecharge $billing) {}

    public function index(Request $request): Response
    {
        $year = [FinancialYear::start()->toDateString(), FinancialYear::end()->toDateString()];

        return Inertia::render('master/billing/Index', [
            'bills' => WalletInvoice::filtered($request->only(self::FILTERS))
                ->latest('id')
                ->paginate(25)
                ->withQueryString()
                ->through(fn (WalletInvoice $bill) => $this->row($bill)),
            'summary' => [
                'year' => FinancialYear::label(),
                'billed' => (float) WalletInvoice::where('status', '!=', WalletInvoice::CANCELLED)
                    ->whereBetween('invoice_date', $year)
                    ->sum('total'),
                'collected' => (float) WalletInvoice::where('status', WalletInvoice::PAID)
                    ->whereBetween('paid_at', [$year[0].' 00:00:00', $year[1].' 23:59:59'])
                    ->sum('total'),
                'outstanding' => (float) WalletInvoice::where('status', WalletInvoice::UNPAID)->sum('total'),
                'overdue' => WalletInvoice::filtered(['status' => 'overdue'])->count(),
            ],
            'admins' => Tenant::orderBy('company_name')->get(['id', 'company_name']),
            'filters' => $request->only(self::FILTERS),
            'razorpay' => $this->razorpay(),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $rows = WalletInvoice::filtered($request->only(self::FILTERS))
            ->latest('id')
            ->get()
            ->map(
                fn (WalletInvoice $bill) => [
                    $bill->invoice_no,
                    $bill->invoice_date->format('d-m-Y'),
                    $bill->due_date?->format('d-m-Y'),
                    $bill->company_name,
                    $bill->tenant_id,
                    $bill->toListArray()['what'],
                    $bill->gstin,
                    (float) $bill->taxable,
                    (float) $bill->cgst,
                    (float) $bill->sgst,
                    (float) $bill->igst,
                    (float) $bill->total,
                    $bill->isOverdue() ? 'overdue' : $bill->status,
                    $bill->paid_at?->format('d-m-Y'),
                    $bill->payment_method,
                    $bill->payment_reference,
                ],
            )
            ->all();

        return Excel::download(
            new ArrayExport(
                [
                    'Bill no.',
                    'Date',
                    'Due',
                    'Admin',
                    'Code',
                    'What',
                    'GSTIN',
                    'Taxable',
                    'CGST',
                    'SGST',
                    'IGST',
                    'Total',
                    'Status',
                    'Paid on',
                    'Method',
                    'Reference',
                ],
                $rows,
            ),
            'softnite-crm-bills-'.now()->format('Y-m-d').'.xlsx',
        );
    }

    public function create(Request $request): Response
    {
        return Inertia::render('master/billing/Create', [
            'admins' => Tenant::orderBy('company_name')
                ->get(['id', 'company_name', 'email', 'mobile'])
                ->map(fn (Tenant $t) => ['id' => $t->id, 'name' => $t->company_name, 'hint' => "{$t->id} · {$t->email}"]),
            'packages' => Package::where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
            'preselect' => $request->input('admin'),
            'razorpay' => $this->razorpay(),
            'dueDate' => today()
                ->addDays(WalletRecharge::settings()['due_days'])
                ->toDateString(),
        ]);
    }

    /** All details of the chosen Admin for the "new bill" form. */
    public function admin(Tenant $tenant): JsonResponse
    {
        $counts = WalletRecharge::agentCounts($tenant);

        return response()->json([
            ...$tenant->only('id', 'company_name', 'contact_person', 'email', 'mobile', 'package_id', 'status', 'billing_mode'),
            'address' => $tenant->billing_address,
            'pincode' => $tenant->billing_pincode,
            'state' => $tenant->billing_state,
            'gstin' => $tenant->billing_gstin,
            'package' => $tenant->package?->name,
            'valid_till' => $tenant->expiry_date?->toDateString(),
            'balance' => (float) $tenant->wallet_balance,
            'partner' => $tenant->softnitePartner?->name,
            'human_agents' => $counts['human'],
            'ai_agents' => $counts['ai'],
            'incoming_numbers' => $tenant->phoneNumbers()->where('direction', PhoneNumber::IN)->count(),
            'outgoing_numbers' => $tenant->phoneNumbers()->where('direction', PhoneNumber::OUT)->count(),
            'unpaid' => WalletInvoice::where('tenant_id', $tenant->id)
                ->where('status', WalletInvoice::UNPAID)
                ->latest('id')
                ->get()
                ->map(fn (WalletInvoice $bill) => ['id' => $bill->id, 'no' => $bill->invoice_no, 'total' => (float) $bill->total]),
        ]);
    }

    /** The bill's lines, GST, total and period, worked out on the server while the form is filled. */
    public function quote(Request $request, Tenant $tenant): JsonResponse
    {
        $data = $request->validate($this->billRules());
        if ($data['kind'] === WalletInvoice::KIND_WALLET) {
            $amount = (float) ($data['amount'] ?? 0);

            return response()->json(
                ['lines' => [['label' => 'Softnite CRM — wallet recharge', 'detail' => '', 'amount' => $amount]]] +
                    WalletRecharge::calculate($amount, $tenant->billing_state),
            );
        }
        $quote = $this->billing->renewalQuote(
            $tenant,
            Package::findOrFail($data['package_id']),
            (int) $data['months'],
            $data['seats'] ?? null,
            $data['ai_seats'] ?? null,
            isset($data['amount']) ? (float) $data['amount'] : null,
        );
        [$from, $to] = WalletRecharge::nextPeriod($tenant, (int) $data['months']);

        return response()->json(
            $quote + ['from' => $from->toDateString(), 'to' => $to->toDateString()] +
                WalletRecharge::calculate($quote['amount'], $tenant->billing_state),
        );
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(
            $this->billRules() + [
                'tenant_id' => ['required', 'exists:tenants,id'],
                'due_date' => ['required', 'date', 'after_or_equal:today'],
                'notes' => ['nullable', 'string', 'max:300'],
                'with_link' => ['boolean'],
                'send_email' => ['boolean'],
            ],
        );
        $tenant = Tenant::findOrFail($data['tenant_id']);
        $by = $request->user()->name.' (Master)';

        if ($data['kind'] === WalletInvoice::KIND_WALLET) {
            $request->validate(['amount' => ['required']]);
            $bill = $this->billing->create($tenant, round((float) $data['amount'], 2), $by);
        } else {
            $bill = $this->billing->createRenewal(
                $tenant,
                Package::findOrFail($data['package_id']),
                (int) $data['months'],
                $data['seats'] ?? null,
                isset($data['amount']) ? (float) $data['amount'] : null,
                $by,
                $data['ai_seats'] ?? null,
            );
        }
        $bill->update(['due_date' => $data['due_date'], 'notes' => trim($bill->notes."\n".($data['notes'] ?? ''))]);
        $this->log('bill_made', $bill, "₹{$bill->total}");

        $problems = [];
        if ($request->boolean('with_link') && SoftniteRazorpay::configured()) {
            $problems[] = $this->problem(fn () => $this->billing->paymentLink($bill), __('payment link not made'));
        }
        if ($request->boolean('send_email')) {
            $problems[] = $this->problem(fn () => $this->billing->email($bill->fresh()), __('email not sent'));
        }
        $problems = array_filter($problems);

        return redirect("/master/billing/{$bill->id}")->with(
            $problems ? 'error' : 'success',
            __('Bill :no made.', ['no' => $bill->invoice_no]).($problems ? ' '.implode('; ', $problems) : ''),
        );
    }

    public function show(WalletInvoice $invoice): Response
    {
        $tenant = Tenant::with('package')->find($invoice->tenant_id);

        return Inertia::render('master/billing/Show', [
            'bill' => [
                ...$this->row($invoice),
                ...$invoice->only(
                    'gstin',
                    'address',
                    'state',
                    'email',
                    'mobile',
                    'notes',
                    'payment_reference',
                    'razorpay_payment_id',
                    'razorpay_link_url',
                    'zoho_status',
                    'zoho_error',
                    'asked_by',
                ),
                'lines' => $invoice->billLines(),
                'period_from' => $invoice->period_from?->toDateString(),
                'taxable' => (float) $invoice->taxable,
                'gst_rate' => (float) $invoice->gst_rate,
                'cgst' => (float) $invoice->cgst,
                'sgst' => (float) $invoice->sgst,
                'igst' => (float) $invoice->igst,
                'paid_at' => $invoice->paid_at?->toIso8601String(),
                'emailed_at' => $invoice->emailed_at?->toIso8601String(),
            ],
            'admin' => $tenant
                ? [
                    'package' => $tenant->package?->name,
                    'valid_till' => $tenant->expiry_date?->toDateString(),
                    'balance' => (float) $tenant->wallet_balance,
                    'status' => $tenant->status,
                ]
                : null,
            'methods' => collect(WalletInvoice::METHODS)->except('razorpay'),
            'razorpay' => $this->razorpay(),
            'zohoOn' => SoftniteZoho::configured(),
            'history' => MasterAuditLog::where('tenant_id', $invoice->tenant_id)
                ->where('details', 'like', "%{$invoice->invoice_no}%")
                ->latest('id')
                ->limit(20)
                ->get()
                ->map(
                    fn ($log) => [
                        'at' => $log->created_at?->toIso8601String(),
                        'text' => str_replace('_', ' ', $log->action).' · '.$log->details,
                    ],
                ),
            'today' => today()->toDateString(),
        ]);
    }

    public function link(WalletInvoice $invoice): RedirectResponse
    {
        return $this->attempt(function () use ($invoice) {
            $this->billing->paymentLink($invoice);

            return __('Payment link is ready — copy it or email the bill.');
        });
    }

    public function check(WalletInvoice $invoice): RedirectResponse
    {
        return $this->attempt(
            fn () => $this->billing->checkLink($invoice) ? __('Paid at Razorpay.') : __('Not paid at Razorpay yet.'),
        );
    }

    /** Paid outside Razorpay: a renewal moves "valid till", a recharge goes into the wallet. */
    public function markPaid(Request $request, WalletInvoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'method' => ['required', Rule::in(array_keys(WalletInvoice::METHODS))],
            'reference' => ['required', 'string', 'max:100'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
        ]);

        return $this->attempt(function () use ($invoice, $data) {
            $bill = $this->billing->markPaid(
                $invoice,
                $data['method'],
                $data['reference'],
                Carbon::parse($data['paid_on'])->setTimeFrom(now()),
            );
            $this->log('bill_paid', $bill, "{$data['method']} {$data['reference']}");

            return $bill->isRenewal() || $bill->isMaintenance()
                ? __('Bill marked paid. :admin is valid till :date.', [
                    'admin' => $bill->company_name,
                    'date' => $bill->period_to->format('d M Y'),
                ])
                : __('Bill marked paid — the wallet is recharged.');
        });
    }

    public function email(Request $request, WalletInvoice $invoice): RedirectResponse
    {
        $data = $request->validate(['to' => ['nullable', 'email', 'max:150']]);

        return $this->attempt(function () use ($invoice, $data) {
            $to = $this->billing->email($invoice, $data['to'] ?? null);
            $this->log('bill_emailed', $invoice, $to);

            return __('Bill emailed to :to.', ['to' => $to]);
        });
    }

    public function zoho(WalletInvoice $invoice, SoftniteZoho $zoho): RedirectResponse
    {
        [$ok, $message] = $zoho->sync($invoice);

        return back()->with($ok ? 'success' : 'error', $message);
    }

    public function cancel(Request $request, WalletInvoice $invoice): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:200']]);

        return $this->attempt(function () use ($invoice, $data) {
            $this->billing->cancel($invoice, $data['reason'] ?? null);
            $this->log('bill_cancelled', $invoice, $data['reason'] ?? '');

            return __('Bill cancelled.');
        });
    }

    public function pdf(WalletInvoice $invoice): HttpResponse
    {
        return response($this->billing->pdf($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.str_replace('/', '-', $invoice->invoice_no).'.pdf"',
        ]);
    }

    private function billRules(): array
    {
        return [
            'kind' => ['required', Rule::in([WalletInvoice::KIND_RENEWAL, WalletInvoice::KIND_WALLET])],
            'package_id' => ['nullable', 'required_if:kind,renewal', 'exists:packages,id'],
            'months' => ['nullable', 'required_if:kind,renewal', 'integer', 'min:1', 'max:36'],
            'seats' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'ai_seats' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'amount' => ['nullable', 'numeric', 'min:1', 'max:10000000'],
        ];
    }

    private function row(WalletInvoice $bill): array
    {
        return $bill->toListArray() + [
            'admin' => $bill->company_name,
            'tenant_id' => $bill->tenant_id,
            'due_date' => $bill->due_date?->toDateString(),
            'shown_status' => $bill->isOverdue() ? 'overdue' : $bill->status,
            'has_link' => (bool) $bill->razorpay_link_url,
            'zoho' => $bill->zoho_status,
        ];
    }

    private function razorpay(): array
    {
        return ['configured' => SoftniteRazorpay::configured(), 'mode' => SoftniteRazorpay::mode()];
    }

    private function log(string $action, WalletInvoice $bill, string $text): void
    {
        MasterAuditLog::record($action, $bill->tenant_id, trim("{$bill->invoice_no} · $text", ' ·'));
    }

    /** Runs an action; its message is shown, or the reason it failed. @param callable(): string $action */
    private function attempt(callable $action): RedirectResponse
    {
        try {
            return back()->with('success', $action());
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', Str::limit($e->getMessage(), 220));
        }
    }

    /** Why an extra step failed, or null. */
    private function problem(callable $action, string $what): ?string
    {
        try {
            $action();

            return null;
        } catch (\Throwable $e) {
            report($e);

            return $what.' ('.Str::limit($e->getMessage(), 120).')';
        }
    }
}
