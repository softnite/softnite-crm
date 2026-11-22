<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A group chat of a partner with several of its agents. Members = the chosen agents and the partner's logins. */
class ChatGroup extends Model
{
    protected $fillable = ['partner_id', 'name'];

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'chat_group_user')->withPivot('last_read_id');
    }

    /** @return HasMany<ChatGroupMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(ChatGroupMessage::class);
    }

    /** Groups a person is in: all groups of the partner for its logins, the chosen ones for an agent of the partner. */
    public function scopeOf(Builder $query, User $user): void
    {
        $query
            ->where('partner_id', $user->partner_id)
            ->when($user->isAgent(), fn ($q) => $q->whereHas('members', fn ($m) => $m->whereKey($user->id)));
    }

    public function has(User $user): bool
    {
        return self::of($user)->whereKey($this->id)->exists();
    }

    public function markRead(User $user, int $lastId): void
    {
        $this->members()->syncWithoutDetaching([$user->id => ['last_read_id' => $lastId]]);
    }

    /** @param int[] $agentIds agents of the partner; its logins are always members */
    public function setMembers(array $agentIds): void
    {
        $this->members()->sync([...$agentIds, ...$this->partner->logins()->pluck('users.id')]);
    }

    /** Messages this member has not seen yet. */
    public function unreadFor(User $user): int
    {
        $read = (int) $this->members()->whereKey($user->id)->value('chat_group_user.last_read_id');

        return $this->messages()->where('id', '>', $read)->where('from_id', '!=', $user->id)->count();
    }
}
