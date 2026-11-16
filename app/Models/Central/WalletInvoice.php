<?php

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * Softnite's GST bill to an Admin. Made and changed only by App\Services\Billing\WalletRecharge.
 *   kind wallet   → when paid, the taxable amount goes into the Admin's wallet
 *   kind renewal  → when paid, the Admin's "valid till" moves forward by $months (and the package is set)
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

    public const CANCELLED = 'cancelled';

    public const METHODS = ['razorpay' => 'Razorpay', 'upi' => 'UPI', 'bank' => 'Bank transfer', 'cash' => 'Cash', 'cheque' => 'Cheque'];

    protected $fillable = [
        'tenant_id', 'invoice_no', 'invoice_date', 'kind', 'package_id', 'package_name', 'months', 'seats', 'ai_seats', 'period_from', 'period_to', 'status', 'company_name', 'gstin', 'address', 'state', 'email', 'mobile',
        'taxable', 'gst_rate', 'cgst', 'sgst', 'igst', 'total', 'razorpay_link_id', 'razorpay_link_url', 'razorpay_payment_id',
        'payment_method', 'payment_reference', 'paid_at', 'notes', 'asked_by',
        'zoho_invoice_id', 'zoho_payment_id', 'zoho_status', 'zoho_error', 'zoho_at',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date', 'paid_at' => 'datetime', 'period_from' => 'date', 'period_to' => 'date',
            'taxable' => 'decimal:2', 'gst_rate' => 'decimal:2', 'cgst' => 'decimal:2', 'sgst' => 'decimal:2', 'igst' => 'decimal:2', 'total' => 'decimal:2',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isRenewal(): bool
    {
        return $this->kind === self::KIND_RENEWAL;
    }

    public function toListArray(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'what' => $this->isRenewal() ? "{$this->package_name} · {$this->months} ".' month(s)' : 'Wallet recharge',
            'period_to' => $this->period_to?->toDateString(),
            'no' => $this->invoice_no,
            'date' => $this->invoice_date->toDateString(),
            'amount' => (float) $this->taxable,
            'total' => (float) $this->total,
            'status' => $this->status,
            'pay_url' => $this->status === self::UNPAID ? $this->razorpay_link_url : null,
            'method' => $this->payment_method ? (self::METHODS[$this->payment_method] ?? $this->payment_method) : null,
            'reference' => $this->payment_reference,
        ];
    }
}
