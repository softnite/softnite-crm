<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The AI's transcript, 5 × 20 score and short summary for one recorded call. */
class AiCallReview extends Model
{
    protected $fillable = ['call_log_id', 'status', 'transcript', 'language', 'marks', 'total', 'summary', 'error'];

    protected function casts(): array
    {
        return ['marks' => 'array'];
    }

    /** @return BelongsTo<CallLog, $this> */
    public function call(): BelongsTo
    {
        return $this->belongsTo(CallLog::class, 'call_log_id');
    }
}
