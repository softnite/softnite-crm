<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * This Admin's copy of a number given by the Master Admin (App\Services\Numbers\NumberAssigner writes it).
 *   direction in   calls to it follow its call flow (CallFlow); without a flow they go to its department
 *   direction out  agents it is given to call leads with it
 *
 * @property string $direction in | out
 * @property ?Carbon $released_at taken back by the Master Admin
 */
class VirtualNumber extends Model
{
    protected $fillable = ['number', 'direction', 'label', 'group_id', 'partner_id', 'call_flow_id', 'is_active', 'released_at'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'released_at' => 'datetime'];
    }

    /** Numbers this Admin has now (not taken back). */
    public function scopeHeld(Builder $query): void
    {
        $query->whereNull('released_at');
    }

    /** Numbers that can be used now. */
    public function scopeUsable(Builder $query): void
    {
        $query->whereNull('released_at')->where('is_active', true);
    }

    /** @return BelongsTo<CallFlow, $this> */
    public function flow(): BelongsTo
    {
        return $this->belongsTo(CallFlow::class, 'call_flow_id');
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * The partner who has this number.
     *
     * @return BelongsTo<Partner, $this>
     */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /**
     * Agents who use this number.
     *
     * @return BelongsToMany<User, $this>
     */
    public function agents(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'number_user');
    }
}
