<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A registration from the public website: a company that needs agents (partner), or someone who wants to work (agent).
 *
 * @property string $type partner | agent
 * @property ?Carbon $follow_up_at
 */
class Signup extends Model
{
    public const PARTNER = 'partner';

    public const AGENT = 'agent';

    public const STATUSES = [
        self::PARTNER => [
            'open' => 'Open',
            'registered' => 'Registered',
            'cancelled' => 'Cancelled',
            'rescheduled' => 'Rescheduled',
        ],
        self::AGENT => ['open' => 'Open', 'joined' => 'Joined', 'cancelled' => 'Cancelled'],
    ];

    protected $fillable = [
        'type',
        'name',
        'mobile',
        'email',
        'city',
        'address',
        'state',
        'company',
        'agents_needed',
        'experience',
        'languages',
        'message',
        'status',
        'remark',
        'follow_up_at',
        'status_at',
    ];

    protected function casts(): array
    {
        return ['languages' => 'array', 'follow_up_at' => 'datetime', 'status_at' => 'datetime'];
    }

    /** Rescheduled ones whose time has come (shown as a notification). */
    public function scopeDue(Builder $query): void
    {
        $query->where('status', 'rescheduled')->where('follow_up_at', '<=', now());
    }
}
