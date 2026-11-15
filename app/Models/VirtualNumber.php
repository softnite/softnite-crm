<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A number given by the operator (e.g. the main incoming number). Calls on it belong to its group.
 * ivr_keys: what each IVR key means (campaign + language), see ivrOption().
 */
class VirtualNumber extends Model
{
    protected $fillable = ['number', 'label', 'group_id', 'ivr_keys', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'ivr_keys' => 'array'];
    }

    /** The IVR choice for a pressed key, e.g. ['key' => '1', 'label' => 'Sales', 'campaign_id' => 3, 'language' => 'hi']. */
    public function ivrOption(?string $key): ?array
    {
        if ($key === null || $key === '') {
            return null;
        }

        return collect($this->ivr_keys ?? [])->firstWhere('key', substr($key, 0, 1));
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }
}
