<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A supervisor's marks for one recorded call: 5 points (config crm.quality_points) × 20 = 100. */
class QualityScore extends Model
{
    protected $fillable = ['call_log_id', 'direction', 'scored_by', 'marks', 'total', 'remarks'];

    protected function casts(): array
    {
        return ['marks' => 'array'];
    }

    /** @return BelongsTo<CallLog, $this> */
    public function call(): BelongsTo
    {
        return $this->belongsTo(CallLog::class, 'call_log_id');
    }

    /** @return BelongsTo<User, $this> */
    public function scorer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scored_by');
    }
}
