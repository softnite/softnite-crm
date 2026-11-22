<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A payment a partner says it made to the call center. The Admin checks the bank and answers.
 *
 * @property Carbon $paid_on
 * @property ?Carbon $decided_at
 */
class Remittance extends Model
{
    public const MODES = [
        'neft' => 'NEFT',
        'rtgs' => 'RTGS',
        'imps' => 'IMPS',
        'upi' => 'UPI',
        'cheque' => 'Cheque',
        'cash' => 'Cash',
    ];

    public const STATUSES = ['open' => 'Open', 'received' => 'Received', 'not_received' => 'Not received'];

    protected $fillable = [
        'partner_id',
        'amount',
        'transaction_id',
        'mode',
        'paid_on',
        'slip_path',
        'remark',
        'status',
        'admin_remark',
        'decided_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_on' => 'date', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** Search text, status and payment dates. */
    public function scopeFiltered(Builder $query, array $filters): void
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $query
            ->when(
                $search !== '',
                fn ($q) => $q->where(
                    fn ($w) => $w
                        ->where('transaction_id', 'like', "%$search%")
                        ->orWhere('remark', 'like', "%$search%")
                        ->orWhereHas(
                            'partner',
                            fn ($p) => $p->where('name', 'like', "%$search%")->orWhere('code', 'like', "%$search%"),
                        ),
                ),
            )
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->whereDate('paid_on', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->whereDate('paid_on', '<=', $to));
    }

    public function toListArray(): array
    {
        return [
            'id' => $this->id,
            'partner' => $this->partner->name,
            'partner_code' => $this->partner->code,
            'amount' => (float) $this->amount,
            'transaction_id' => $this->transaction_id,
            'mode' => self::MODES[$this->mode] ?? $this->mode,
            'paid_on' => $this->paid_on->toDateString(),
            'has_slip' => $this->slip_path !== null,
            'remark' => $this->remark,
            'status' => $this->status,
            'admin_remark' => $this->admin_remark,
            'decided_at' => $this->decided_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
