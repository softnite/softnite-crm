<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A department (a team of agents), e.g. "Sales" or "Support". Call flows, numbers and campaigns point to it.
 *
 * @property string $ring_strategy see RING
 * @property int $ring_seconds how long each agent's phone rings
 * @property string $no_answer see NO_ANSWER
 */
class Group extends Model
{
    public const RING = [
        'in_order' => 'One by one, in the order below',
        'rotate' => 'Take turns (who waited longest)',
        'all' => 'All phones together',
    ];

    public const NO_ANSWER = [
        'callback' => 'Make a call-back for an agent',
        'voicemail' => 'Voicemail',
        'department' => 'Another department',
    ];

    protected $fillable = [
        'name',
        'description',
        'ring_strategy',
        'ring_seconds',
        'no_answer',
        'fallback_group_id',
        'sticky_agent',
    ];

    protected function casts(): array
    {
        return ['sticky_agent' => 'boolean', 'ring_seconds' => 'integer'];
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('position')->orderByPivot('position');
    }

    /** @return BelongsTo<self, $this> */
    public function fallback(): BelongsTo
    {
        return $this->belongsTo(self::class, 'fallback_group_id');
    }
}
