<?php

namespace App\Models;

use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A person to call. The full phone / email are stored but must never reach an agent's screen:
 * use toAgentArray() for agents (masked) — Admins see the full number only via a logged "Show" click.
 *
 * @property int $id
 * @property string $phone
 * @property ?string $email
 * @property string $status
 * @property ?Carbon $reschedule_at
 */
class Lead extends Model
{
    public const STATUS_NEW = 'new';

    public const STATUS_MISSED_CALL = 'missed_call';

    /** Statuses that still need work from an agent. */
    public const OPEN_STATUSES = ['new', 'reschedule', 'not_connected', 'not_answered', 'missed_call'];

    protected $fillable = [
        'campaign_id',
        'name',
        'phone',
        'phone_2',
        'email',
        'state',
        'city',
        'address',
        'product',
        'language',
        'source',
        'source_ref',
        'status',
        'assigned_to',
        'reschedule_at',
        'attempts',
        'last_called_at',
        'is_dnd',
        'is_invalid',
        'extra',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'reschedule_at' => 'datetime',
            'last_called_at' => 'datetime',
            'is_dnd' => 'boolean',
            'is_invalid' => 'boolean',
            'extra' => 'array',
        ];
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return HasMany<LeadActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(LeadActivity::class)->latest('id');
    }

    /** @return HasMany<CallLog, $this> */
    public function calls(): HasMany
    {
        return $this->hasMany(CallLog::class)->latest('id');
    }

    /** Leads an agent can work on: not DND, not invalid, still open. */
    public function scopeWorkable(Builder $query): Builder
    {
        return $query->where('is_dnd', false)->where('is_invalid', false)->whereIn('status', self::OPEN_STATUSES);
    }

    /** Leads of a partner's campaigns, and callers who reached one of the partner's agents or numbers. */
    public function scopeForPartner(Builder $query, Partner $partner): void
    {
        $query->where(
            fn ($q) => $q
                ->whereHas('campaign', fn ($c) => $c->where('partner_id', $partner->id))
                ->orWhere(
                    fn ($w) => $w
                        ->whereNull('campaign_id')
                        ->where('source', 'incoming')
                        ->where(
                            fn ($x) => $x
                                ->whereIn('source_ref', $partner->numbers()->pluck('number'))
                                ->orWhereHas('agent', fn ($a) => $a->where('partner_id', $partner->id)),
                        ),
                ),
        );
    }

    public function maskedPhone(): string
    {
        return Phone::mask($this->phone);
    }

    /** Everything an agent may see about this lead — phone and email always masked. */
    public function toAgentArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name ?: 'Customer',
            'phone' => $this->maskedPhone(),
            'email' => Phone::maskEmail($this->email),
            'state' => $this->state,
            'city' => $this->city,
            'language' => $this->language,
            'source' => $this->source,
            'status' => $this->status,
            'attempts' => $this->attempts,
            'reschedule_at' => $this->reschedule_at?->toIso8601String(),
            'campaign' => $this->campaign?->name,
            'phone_2' => $this->phone_2 ? Phone::mask($this->phone_2) : null,
            'address' => $this->address,
            'product' => $this->product,
            'extra' => $this->extra,
        ];
    }

    public function log(string $type, ?string $outcome = null, ?string $note = null, array $meta = []): LeadActivity
    {
        return $this->activities()->create([
            'user_id' => auth()->id(),
            'type' => $type,
            'outcome' => $outcome,
            'note' => $note,
            'meta' => $meta ?: null,
        ]);
    }
}
