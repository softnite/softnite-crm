<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A message from a manager to all agents (group_id empty) or to one group. */
class Notice extends Model
{
    protected $fillable = ['title', 'body', 'group_id', 'is_important', 'created_by'];

    protected function casts(): array
    {
        return ['is_important' => 'boolean'];
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsToMany<User, $this> */
    public function readers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'notice_reads')->withPivot('read_at');
    }

    /** Notices this agent should see: for everyone, or for a group the agent is in. */
    public function scopeFor(Builder $query, User $agent): Builder
    {
        $groups = $agent->groups()->pluck('groups.id');

        return $query->where(fn ($q) => $q->whereNull('group_id')->orWhereIn('group_id', $groups));
    }
}
