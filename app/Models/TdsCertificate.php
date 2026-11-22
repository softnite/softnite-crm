<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A TDS certificate a partner uploaded for a month. The Admin accepts or rejects it with a remark.
 *
 * @property ?Carbon $decided_at
 */
class TdsCertificate extends Model
{
    public const STATUSES = ['open' => 'Open', 'accepted' => 'Accepted', 'rejected' => 'Rejected'];

    protected $fillable = ['partner_id', 'month', 'year', 'path', 'remark', 'status', 'admin_remark', 'decided_at', 'created_by'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** Search text, status, month and year of the certificate. */
    public function scopeFiltered(Builder $query, array $filters): void
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $query
            ->when(
                $search !== '',
                fn ($q) => $q->whereHas(
                    'partner',
                    fn ($p) => $p->where('name', 'like', "%$search%")->orWhere('code', 'like', "%$search%"),
                ),
            )
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['month'] ?? null, fn ($q, $month) => $q->where('month', $month))
            ->when($filters['year'] ?? null, fn ($q, $year) => $q->where('year', $year));
    }

    public function toListArray(): array
    {
        return [
            'id' => $this->id,
            'partner' => $this->partner->name,
            'partner_code' => $this->partner->code,
            'month' => $this->month,
            'year' => $this->year,
            'remark' => $this->remark,
            'status' => $this->status,
            'admin_remark' => $this->admin_remark,
            'decided_at' => $this->decided_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
