<?php

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * Softnite's GST bill to an Admin. Made and changed only by App\Services\Billing\WalletRecharge.
 *   kind wallet   → when paid, the taxable amount goes into the Admin's wallet
 *   kind renewal  → when paid, the Admin's "valid till" moves forward by $months (and the package is set)
 *   kind maintenance  → when paid, the yearly maintenance is paid for one more year
 *
 * @property string $status unpaid | paid | cancelled
 * @property Carbon $invoice_date
 * @property ?Carbon $paid_at
 */
class WalletInvoice extends Model
{
    use CentralConnection;

    public const UNPAID = 'unpaid';

    public const PAID = 'paid';

    public const KIND_WALLET = 'wallet';

    public const KIND_RENEWAL = 'renewal';

    public const KIND_MAINTENANCE = 'maintenance';

    public const CANCELLED = 'cancelled';

    public const METHODS = [
        'razorpay' => 'Razorpay',
        'upi' => 'UPI',
        'bank' => 'Bank transfer',
        'cash' => 'Cash',
        'cheque' => 'Cheque',
    ];

    protected $fillable = [
        'tenant_id',
        'invoice_no',
        'invoice_date',
        'due_date',
        'kind',
        'package_id',
        'package_name',
        'months',
        'seats',
        'ai_seats',
        'period_from',
        'period_to',
        'lines',
        'status',
        'company_name',
        'gstin',
        'address',
        'state',
        'email',
        'mobile',
        'taxable',
        'gst_rate',
        'cgst',
        'sgst',
        'igst',
        'total',
        'razorpay_link_id',
        'razorpay_link_url',
        'razorpay_payment_id',
        'payment_method',
        'payment_reference',
        'paid_at',
        'emailed_at',
        'notes',
        'asked_by',
        'zoho_invoice_id',
        'zoho_payment_id',
        'zoho_status',
        'zoho_error',
        'zoho_at',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'paid_at' => 'datetime',
            'period_from' => 'date',
            'period_to' => 'date',
            'due_date' => 'date',
            'emailed_at' => 'datetime',
            'lines' => 'array',
            'taxable' => 'decimal:2',
            'gst_rate' => 'decimal:2',
            'cgst' => 'decimal:2',
            'sgst' => 'decimal:2',
            'igst' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isRenewal(): bool
    {
        return $this->kind === self::KIND_RENEWAL;
    }

    public function isMaintenance(): bool
    {
        return $this->kind === self::KIND_MAINTENANCE;
    }

    /** What the bill is for, in one line. */
    public function what(): string
    {
        return match ($this->kind) {
            self::KIND_RENEWAL => "{$this->package_name} · {$this->months} month(s)",
            self::KIND_MAINTENANCE => 'Yearly maintenance',
            default => 'Wallet recharge',
        };
    }

    public function isOverdue(): bool
    {
        return $this->status === self::UNPAID && $this->due_date && $this->due_date->lt(today());
    }

    /** What the bill is made of; bills from before lines were kept have one line. @return list<array{label: string, detail: string, amount: float}> */
    public function billLines(): array
    {
        return $this->lines ?: [
            [
                'label' => $this->isRenewal()
                    ? "Softnite CRM — {$this->package_name} package"
                    : 'Softnite CRM — wallet recharge',
                'detail' => $this->isRenewal()
                    ? "{$this->seats} human".
                        ($this->ai_seats ? " + {$this->ai_seats} AI" : '').
                        " agents × {$this->months} month(s)"
                    : 'Prepaid credit for paid services; added to the wallet when paid',
                'amount' => (float) $this->taxable,
            ],
        ];
    }

    /** The bill list's filters: text, status (overdue too), Admin, dates. */
    public function scopeFiltered(Builder $query, array $filters): void
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $status = $filters['status'] ?? null;
        $query
            ->when(
                $search !== '',
                fn ($q) => $q->where(
                    fn ($w) => $w
                        ->where('invoice_no', 'like', "%$search%")
                        ->orWhere('company_name', 'like', "%$search%")
                        ->orWhere('tenant_id', 'like', "%$search%"),
                ),
            )
            ->when($status === 'overdue', fn ($q) => $q->where('status', self::UNPAID)->whereDate('due_date', '<', today()))
            ->when(in_array($status, [self::UNPAID, self::PAID, self::CANCELLED], true), fn ($q) => $q->where('status', $status))
            ->when($filters['tenant'] ?? null, fn ($q, $tenant) => $q->where('tenant_id', $tenant))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->whereDate('invoice_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->whereDate('invoice_date', '<=', $to));
    }

    public function toListArray(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'what' => $this->what(),
            'period_to' => $this->period_to?->toDateString(),
            'no' => $this->invoice_no,
            'date' => $this->invoice_date->toDateString(),
            'amount' => (float) $this->taxable,
            'total' => (float) $this->total,
            'status' => $this->status,
            'pay_url' => $this->status === self::UNPAID ? $this->razorpay_link_url : null,
            'method' => $this->payment_method ? self::METHODS[$this->payment_method] ?? $this->payment_method : null,
            'reference' => $this->payment_reference,
        ];
    }
}
