<?php

namespace App\Models;

use App\Services\Alerts\Alerts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An agent's leave request.
 *
 * @property Carbon $from_date
 * @property Carbon $to_date
 * @property string $kind paid | unpaid
 * @property string $status pending | approved | rejected | cancelled
 */
class LeaveRequest extends Model
{
    public const KINDS = ['paid' => 'Paid leave', 'unpaid' => 'Unpaid leave'];

    protected $fillable = [
        'user_id',
        'from_date',
        'to_date',
        'kind',
        'reason',
        'status',
        'decided_by',
        'decided_by_name',
        'decided_at',
        'note',
    ];

    protected function casts(): array
    {
        return ['from_date' => 'date', 'to_date' => 'date', 'decided_at' => 'datetime'];
    }

    /** A new request → the agent's partner is told; a decision → the agent is told (whoever decided). */
    protected static function booted(): void
    {
        static::created(function (LeaveRequest $leave) {
            $logins = $leave->user?->partner?->logins()->where('is_active', true)->get() ?? [];
            app(Alerts::class)->send(
                $logins,
                'leave',
                ':agent asked for leave from :from to :to.',
                [
                    'agent' => $leave->user?->name,
                    'from' => $leave->from_date->format('d M'),
                    'to' => $leave->to_date->format('d M'),
                ],
                '/partner/leaves',
            );
        });
        static::updated(function (LeaveRequest $leave) {
            if (! $leave->wasChanged('status') || ! $leave->user) {
                return;
            }
            $texts = [
                'approved' => 'Your leave from :from to :to is approved.',
                'rejected' => 'Your leave from :from to :to is rejected.',
            ];
            if (isset($texts[$leave->status])) {
                app(Alerts::class)->send(
                    [$leave->user],
                    'leave',
                    $texts[$leave->status],
                    [
                        'from' => $leave->from_date->format('d M'),
                        'to' => $leave->to_date->format('d M'),
                    ],
                    '/agent/leave',
                );
            }
        });
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Leave of agents the Admin handles (not those on Softnite's payroll), or only Softnite's. */
    public function scopePayrollBy(Builder $query, string $by): Builder
    {
        return $query->whereHas('user', fn ($u) => $u->where('payroll_by', $by));
    }

    /** Approved leave that touches the dates from … to. */
    public function scopeApprovedBetween(Builder $query, Carbon $from, Carbon $to): Builder
    {
        return $query->where('status', 'approved')->where('from_date', '<=', $to)->where('to_date', '>=', $from);
    }

    public function days(): int
    {
        return (int) $this->from_date->diffInDays($this->to_date) + 1;
    }

    public function toListArray(): array
    {
        return [
            'id' => $this->id,
            'agent' => $this->user?->name,
            'from' => $this->from_date->toDateString(),
            'to' => $this->to_date->toDateString(),
            'days' => $this->days(),
            'kind' => $this->kind,
            'reason' => $this->reason,
            'status' => $this->status,
            'note' => $this->note,
            'decided_by' => $this->decider?->name ?? $this->decided_by_name,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
