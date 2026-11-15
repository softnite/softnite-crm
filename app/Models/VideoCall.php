<?php

namespace App\Models;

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

    protected $fillable = ['caller_id', 'callee_id', 'status', 'offer', 'answer', 'answered_at', 'ended_at', 'recording_path', 'recording_chunks', 'recording_bytes'];

    protected $hidden = ['offer', 'answer'];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function caller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'caller_id');
    }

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
