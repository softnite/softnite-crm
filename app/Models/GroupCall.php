<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A video call of several people. Made and changed only by App\Services\Video\GroupCalls.
 *
 * @property string $status open | ended
 * @property ?Carbon $started_at the second person came in (a call nobody else joined is free)
 * @property ?Carbon $ended_at
 */
class GroupCall extends Model
{
    protected $fillable = [
        'started_by',
        'chat_group_id',
        'title',
        'room',
        'status',
        'started_at',
        'ended_at',
        'end_reason',
        'charged_minutes',
        'charged_amount',
    ];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ended_at' => 'datetime', 'charged_amount' => 'decimal:2'];
    }

    /** @return BelongsTo<User, $this> */
    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    /** @return HasMany<GroupCallUser, $this> */
    public function people(): HasMany
    {
        return $this->hasMany(GroupCallUser::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /** Started minutes of every person, together. */
    public function personMinutes(): int
    {
        return (int) $this->people()->get()->sum(fn (GroupCallUser $person) => $person->minutes());
    }
}
