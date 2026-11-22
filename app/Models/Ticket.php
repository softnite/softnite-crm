<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A service request from a partner. Made and changed by App\Services\Partners\ServiceRequests.
 *
 * @property string $ticket_no e.g. SR-260001
 * @property string $type key of TYPES
 * @property string $status open, or one of the type's answers
 */
class Ticket extends Model
{
    private const RESOLVE = ['resolved' => 'Resolved', 'cancelled' => 'Cancelled'];

    private const APPROVE = ['approved' => 'Approved', 'rejected' => 'Rejected'];

    /** group = request type, name = sub-type, needs = what the partner chooses, answers = what the Admin may set. */
    public const TYPES = [
        'agent_addition' => [
            'group' => 'Agent services',
            'name' => 'Agent addition',
            'needs' => 'services',
            'answers' => self::RESOLVE,
        ],
        'agent_deletion' => [
            'group' => 'Agent services',
            'name' => 'Agent deletion',
            'needs' => 'agent',
            'answers' => self::RESOLVE,
        ],
        'agent_quality' => [
            'group' => 'Agent services',
            'name' => 'Agent quality issue',
            'needs' => 'agent',
            'answers' => self::RESOLVE,
        ],
        'billing' => ['group' => 'Billing issue', 'name' => 'Billing issue', 'needs' => null, 'answers' => self::RESOLVE],
        'change_incoming' => [
            'group' => 'Virtual number',
            'name' => 'Change incoming number',
            'needs' => 'number',
            'answers' => self::APPROVE,
        ],
        'change_outgoing' => [
            'group' => 'Virtual number',
            'name' => 'Change outgoing number',
            'needs' => 'agent',
            'answers' => self::APPROVE,
        ],
        'deactivation' => [
            'group' => 'Service deactivation',
            'name' => 'Service deactivation',
            'needs' => null,
            'answers' => ['deactivated' => 'Deactivated', 'rejected' => 'Rejected'],
        ],
        'technical' => ['group' => 'Other services', 'name' => 'Technical issues', 'needs' => null, 'answers' => self::RESOLVE],
    ];

    public const STATUSES = ['open' => 'Open'] + self::RESOLVE + self::APPROVE + ['deactivated' => 'Deactivated'];

    protected $fillable = [
        'ticket_no',
        'partner_id',
        'type',
        'campaign_id',
        'subject',
        'details',
        'category',
        'priority',
        'status',
        'created_by',
    ];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<TicketReply, $this> */
    public function replies(): HasMany
    {
        return $this->hasMany(TicketReply::class)->oldest('id');
    }

    public static function label(string $type): string
    {
        $info = self::TYPES[$type];

        return $info['group'] === $info['name'] ? $info['name'] : "{$info['group']} — {$info['name']}";
    }

    /** Search text, status, type and the dates it was made. */
    public function scopeFiltered(Builder $query, array $filters): void
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $query
            ->when(
                $search !== '',
                fn ($q) => $q->where(
                    fn ($w) => $w
                        ->where('ticket_no', 'like', "%$search%")
                        ->orWhere('subject', 'like', "%$search%")
                        ->orWhereHas(
                            'partner',
                            fn ($p) => $p->where('name', 'like', "%$search%")->orWhere('code', 'like', "%$search%"),
                        ),
                ),
            )
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->whereDate('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->whereDate('created_at', '<=', $to));
    }

    public function toListArray(): array
    {
        return [
            'id' => $this->id,
            'no' => $this->ticket_no,
            'type' => $this->type,
            'subject' => $this->subject,
            'details' => $this->details ?? [],
            'status' => $this->status,
            'partner' => $this->partner?->name,
            'created_at' => $this->created_at->toIso8601String(),
            'history' => $this->replies->map(
                fn (TicketReply $reply) => [
                    'at' => $reply->created_at,
                    'by' => $reply->user?->name,
                    'text' => $reply->body,
                    'status' => $reply->status,
                ],
            ),
        ];
    }
}
