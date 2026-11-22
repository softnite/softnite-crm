<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One invited person of a group call.
 *
 * @property ?Carbon $declined_at
 * @property ?Carbon $joined_at
 * @property ?Carbon $last_seen_at
 * @property ?Carbon $left_at
 * @property int $seconds of earlier visits to the call
 */
class GroupCallUser extends Model
{
    /** Nothing heard from the person's screen for this long = gone (closed browser, no internet). */
    public const GONE_AFTER_SECONDS = 60;

    public $timestamps = false;

    protected $fillable = ['group_call_id', 'user_id', 'declined_at', 'joined_at', 'last_seen_at', 'left_at', 'seconds'];

    protected function casts(): array
    {
        return [
            'declined_at' => 'datetime',
            'joined_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'left_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<GroupCall, $this> */
    public function call(): BelongsTo
    {
        return $this->belongsTo(GroupCall::class, 'group_call_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** People in the call right now. */
    public function scopePresent(Builder $query): void
    {
        $query
            ->whereNotNull('joined_at')
            ->whereNull('left_at')
            ->where('last_seen_at', '>=', now()->subSeconds(self::GONE_AFTER_SECONDS));
    }

    /** Started minutes in the call so far. */
    public function minutes(): int
    {
        $now = $this->joined_at && ! $this->left_at ? (int) $this->joined_at->diffInSeconds($this->last_seen_at ?? now()) : 0;

        return (int) ceil(($this->seconds + $now) / 60);
    }

    /** Ends this visit to the call; someone whose screen went silent left when it was last heard. */
    public function leave(): void
    {
        if (! $this->joined_at || $this->left_at) {
            return;
        }
        $silent = $this->last_seen_at && $this->last_seen_at->lt(now()->subSeconds(self::GONE_AFTER_SECONDS));
        $left = $silent ? $this->last_seen_at : now();
        $this->update(['left_at' => $left, 'seconds' => $this->seconds + (int) $this->joined_at->diffInSeconds($left)]);
    }
}
