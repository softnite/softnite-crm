<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One agent's part of a call. A call that was transferred has several. Written by App\Services\Calls\CallLegs.
 *
 * @property ?Carbon $started_at
 * @property ?Carbon $answered_at
 * @property ?Carbon $ended_at
 * @property ?Carbon $held_at on hold since
 */
class CallLeg extends Model
{
    public const FIRST = 'first';

    public const TRANSFER = 'transfer';

    protected $fillable = [
        'call_log_id',
        'agent_id',
        'agent_name',
        'agent_number',
        'how',
        'transferred_by',
        'note',
        'started_at',
        'answered_at',
        'ended_at',
        'held_at',
        'hold_seconds',
        'talk_seconds',
    ];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'answered_at' => 'datetime', 'ended_at' => 'datetime', 'held_at' => 'datetime'];
    }

    /** @return BelongsTo<CallLog, $this> */
    public function call(): BelongsTo
    {
        return $this->belongsTo(CallLog::class, 'call_log_id');
    }

    /** @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    /** @return BelongsTo<User, $this> */
    public function transferredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'transferred_by');
    }

    /** Still going on. A call whose end the operator never reported counts as over after 4 hours. */
    public function scopeLive(Builder $query): void
    {
        $query->whereNull('ended_at')->where('started_at', '>=', now()->subHours(4));
    }

    /** For the Admin's "steps of this call". */
    public function toStep(): array
    {
        return [
            'id' => $this->id,
            'agent' => $this->agent_name ?? ($this->agent?->name ?? '—'),
            'number' => $this->agent_number,
            'how' => $this->how,
            'from' => $this->transferredBy?->name,
            'note' => $this->note,
            'started_at' => $this->started_at?->toIso8601String(),
            'answered_at' => $this->answered_at?->toIso8601String(),
            'ended_at' => $this->ended_at?->toIso8601String(),
            'on_hold' => $this->ended_at === null && $this->held_at !== null,
            'hold_seconds' => $this->hold_seconds,
            'talk_seconds' => $this->talk_seconds,
        ];
    }
}
