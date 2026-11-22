<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A calling job, e.g. "Diwali offer to old customers".
 * Has one script (+ questions & answers) per language; its leads go to the agents of its group.
 */
class Campaign extends Model
{
    protected $fillable = ['name', 'group_id', 'partner_id', 'description', 'status', 'created_by'];

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * The client company this campaign is run for (optional).
     *
     * @return BelongsTo<Partner, $this>
     */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** @return HasMany<CampaignScript, $this> */
    public function scripts(): HasMany
    {
        return $this->hasMany(CampaignScript::class);
    }

    /** @return HasMany<Lead, $this> */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    /** Script in the agent's language; else Hindi; else English; else the first one. */
    public function scriptFor(string $language): ?CampaignScript
    {
        $scripts = $this->scripts->keyBy('language');

        return $scripts[$language] ?? ($scripts['hi'] ?? ($scripts['en'] ?? $scripts->first()));
    }
}
