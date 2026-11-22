<?php

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A mobile / virtual number owned by Softnite. Given to one Admin at a time (tenant_id), or free.
 * Assign and release only through App\Services\Numbers\NumberAssigner.
 *
 * @property string $direction in | out
 * @property ?string $tenant_id
 * @property ?Carbon $assigned_at
 */
class PhoneNumber extends Model
{
    use CentralConnection;

    public const IN = 'in';

    public const OUT = 'out';

    public const DIRECTIONS = [self::IN => 'Incoming', self::OUT => 'Outgoing'];

    protected $fillable = ['number', 'direction', 'operator', 'remark', 'is_active', 'tenant_id', 'assigned_at'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'assigned_at' => 'datetime'];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function scopeFree(Builder $query): void
    {
        $query->whereNull('tenant_id');
    }

    public function isAssigned(): bool
    {
        return $this->tenant_id !== null;
    }

    /** The list page's filters: text, direction, and free / assigned / off. */
    public function scopeFiltered(Builder $query, array $filters): void
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $query
            ->when(
                $search !== '',
                fn ($q) => $q->where(
                    fn ($w) => $w
                        ->where('number', 'like', "%$search%")
                        ->orWhere('operator', 'like', "%$search%")
                        ->orWhere('remark', 'like', "%$search%")
                        ->orWhereHas('tenant', fn ($t) => $t->where('company_name', 'like', "%$search%")),
                ),
            )
            ->when($filters['direction'] ?? null, fn ($q, $direction) => $q->where('direction', $direction))
            ->when($filters['tenant'] ?? null, fn ($q, $tenant) => $q->where('tenant_id', $tenant));

        match ($filters['state'] ?? null) {
            'free' => $query->whereNull('tenant_id'),
            'assigned' => $query->whereNotNull('tenant_id'),
            'off' => $query->where('is_active', false),
            default => null,
        };
    }
}
