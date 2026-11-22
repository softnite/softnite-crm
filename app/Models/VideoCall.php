<?php

namespace App\Models;

use App\Services\Billing\VideoCallBilling;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One video call between two people (see the video_calls migration).
 *
 * @property string $status ringing | active | ended | missed | declined
 * @property ?Carbon $answered_at
 * @property ?Carbon $ended_at
 */
class VideoCall extends Model
{
    /** A call nobody picks up for this many seconds counts as missed. */
    public const RING_SECONDS = 45;

    protected $fillable = [
        'caller_id',
        'callee_id',
        'status',
        'offer',
        'answer',
        'answered_at',
        'ended_at',
        'recording_path',
        'recording_disk',
        'recording_chunks',
        'recording_bytes',
        'end_reason',
    ];

    protected $hidden = ['offer', 'answer'];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** When a call that was live ends (hang up, wallet empty, browser closed) its minutes are charged to the wallet. */
    protected static function booted(): void
    {
        static::updated(function (VideoCall $call) {
            if ($call->wasChanged('status') && $call->getOriginal('status') === 'active') {
                app(VideoCallBilling::class)->charge($call);
            }
        });
    }

    /** @return BelongsTo<User, $this> */
    public function caller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'caller_id');
    }

    /** @return BelongsTo<User, $this> */
    public function callee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'callee_id');
    }

    public function involves(User $user): bool
    {
        return in_array($user->id, [$this->caller_id, $this->callee_id], true);
    }

    /** Seconds the two people were connected. */
    public function seconds(): int
    {
        return $this->answered_at ? (int) $this->answered_at->diffInSeconds($this->ended_at ?? now()) : 0;
    }

    /** Ringing too long → missed. Called whenever someone looks at the call. */
    public function expireIfUnanswered(): void
    {
        if ($this->status === 'ringing' && $this->created_at->lt(now()->subSeconds(self::RING_SECONDS))) {
            $this->update(['status' => 'missed', 'ended_at' => now()]);
        }
    }
}
