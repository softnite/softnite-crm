<?php

namespace App\Models;

use App\Support\Menus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Training the Admin gives to chosen agents: PDF, audio and video files in one or more languages.
 * (Videos a partner shares with its agents are TrainingVideo.)
 */
class Training extends Model
{
    protected $fillable = ['title', 'note'];

    protected static function booted(): void
    {
        // One by one, so every file is removed from the disk too
        static::deleting(fn (Training $training) => $training->files->each->delete());
    }

    /** @return HasMany<TrainingFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(TrainingFile::class);
    }

    /**
     * Agents who see it.
     *
     * @return BelongsToMany<User, $this>
     */
    public function agents(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'training_user');
    }

    public function mayBeSeenBy(User $user): bool
    {
        return $user->isManager()
            ? Menus::allows($user, 'training')
            : $user->isAgent() && $this->agents()->whereKey($user->id)->exists();
    }

    public function toListArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'note' => $this->note,
            'at' => $this->created_at?->toIso8601String(),
            'files' => $this->files->map(fn (TrainingFile $file) => $file->toListArray())->values(),
        ];
    }
}
