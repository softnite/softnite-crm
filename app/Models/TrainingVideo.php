<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

/**
 * A video a partner shares with chosen agents. The file is private (disk "local") and is deleted with the row.
 *
 * @property string $path
 */
class TrainingVideo extends Model
{
    protected $fillable = ['partner_id', 'title', 'path', 'size'];

    protected static function booted(): void
    {
        static::deleted(fn (TrainingVideo $video) => Storage::disk('local')->delete($video->path));
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /**
     * Agents who may watch it.
     *
     * @return BelongsToMany<User, $this>
     */
    public function agents(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'training_video_user');
    }

    public function mayBeWatchedBy(User $user): bool
    {
        return $user->isPartner()
            ? $user->partner_id === $this->partner_id
            : $user->isAgent() && $user->partner_id === $this->partner_id && $this->agents()->whereKey($user->id)->exists();
    }

    public function toListArray(): array
    {
        $days = (int) config('crm.training_videos.keep_days');

        return [
            'id' => $this->id,
            'title' => $this->title,
            'size_mb' => round($this->size / 1048576, 1),
            'at' => $this->created_at?->toIso8601String(),
            'deleted_on' => $this->created_at?->copy()->addDays($days)->toDateString(),
        ];
    }
}
