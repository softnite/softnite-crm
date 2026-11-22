<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A call in one language: the text, and the spoken audio (App\Services\Ai\RecordingVoice).
 *
 * @property string $language code of config crm.languages
 * @property string $status working | done | failed
 * @property ?array $lines [['who' => '1', 'text' => '…'], …]
 */
class CallVoice extends Model
{
    protected $fillable = ['call_log_id', 'language', 'status', 'lines', 'audio_path', 'error'];

    protected function casts(): array
    {
        return ['lines' => 'array'];
    }

    protected static function booted(): void
    {
        static::deleted(fn (CallVoice $voice) => $voice->audio_path && Storage::disk('local')->delete($voice->audio_path));
    }

    /** @return BelongsTo<CallLog, $this> */
    public function call(): BelongsTo
    {
        return $this->belongsTo(CallLog::class, 'call_log_id');
    }
}
