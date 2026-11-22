<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What was said in a call, made once from its recording (App\Services\Ai\RecordingVoice).
 *
 * @property string $status working | done | failed
 * @property ?array $lines [['who' => '1', 'text' => '…'], …]
 */
class CallTranscript extends Model
{
    protected $fillable = ['call_log_id', 'status', 'job_id', 'language', 'lines', 'error'];

    protected function casts(): array
    {
        return ['lines' => 'array'];
    }
}
