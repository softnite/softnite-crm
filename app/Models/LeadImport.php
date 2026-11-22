<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Result of one Excel upload: how many rows were added, duplicate, DND or invalid. */
class LeadImport extends Model
{
    protected $fillable = ['file_name', 'campaign_id', 'total', 'added', 'duplicates', 'dnd', 'invalid', 'created_by'];

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}
