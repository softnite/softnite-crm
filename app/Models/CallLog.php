<?php

namespace App\Models;

use App\Support\Phone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * One call, filled in step by step by the operator's webhooks (dial → attended → post, or missed).
 * "cli" is the customer's number — show it to agents only through Phone::mask().
 *
 * @property ?Carbon $started_at
 * @property int $talk_seconds
 */
class CallLog extends Model
{
    protected $fillable = [
        'operator',
        'call_id',
        'direction',
        'last_event',
        'dni',
        'cli',
        'lead_id',
        'agent_id',
        'group_id',
        'language',
        'agent_name',
        'agent_number',
        'dtmf',
        'dial_status',
        'started_at',
        'ended_at',
        'agent_started_at',
        'agent_ended_at',
        'total_seconds',
        'talk_seconds',
        'recording_url',
        'is_missed',
        'called_back_at',
        'charged_amount',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'agent_started_at' => 'datetime',
            'agent_ended_at' => 'datetime',
            'called_back_at' => 'datetime',
            'is_missed' => 'boolean',
        ];
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    /**
     * One part per agent who had the call, in order.
     *
     * @return HasMany<CallLeg, $this>
     */
    public function legs(): HasMany
    {
        return $this->hasMany(CallLeg::class)->orderBy('id');
    }

    /** @return HasOne<QualityScore, $this> */
    public function quality(): HasOne
    {
        return $this->hasOne(QualityScore::class);
    }

    /**
     * The AI's transcript and score (Phase 2), when AI scoring is on.
     *
     * @return HasOne<AiCallReview, $this>
     */
    public function aiReview(): HasOne
    {
        return $this->hasOne(AiCallReview::class);
    }

    /** The recording link, only if it is a normal web address (never a local file or other scheme). */
    public function safeRecordingUrl(): ?string
    {
        return $this->recording_url && preg_match('#^https?://#i', $this->recording_url) ? $this->recording_url : null;
    }

    /** For tables and the agent app: no full customer number. */
    public function toListArray(): array
    {
        return [
            'id' => $this->id,
            'direction' => $this->direction,
            'customer' => $this->lead?->name ?: 'Customer',
            'phone' => Phone::mask($this->cli),
            'lead_id' => $this->lead_id,
            'agent' => $this->agent?->name ?? $this->agent_name,
            'dni' => $this->dni,
            'dtmf' => $this->dtmf,
            'status' => $this->dial_status ?? ucfirst($this->last_event),
            'is_missed' => $this->is_missed,
            'started_at' => $this->started_at?->toIso8601String(),
            'talk_seconds' => $this->talk_seconds,
            'total_seconds' => $this->total_seconds,
            'has_recording' => (bool) $this->recording_url,
            'quality' => $this->quality?->total,
            'transfers' => (int) ($this->transfers_count ?? 0),
            'charged' => (float) $this->charged_amount,
            'ai_total' => $this->relationLoaded('aiReview') ? $this->aiReview?->total : null,
            'ai_summary' => $this->relationLoaded('aiReview') ? $this->aiReview?->summary : null,
        ];
    }
}
