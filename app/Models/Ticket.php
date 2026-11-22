<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A service request from a partner, with a conversation (replies). status: open | in_progress | closed */
class Ticket extends Model
{
    public const CATEGORIES = [
        'new_campaign' => 'New campaign',
        'agents' => 'Agents',
        'leads' => 'Leads',
        'report' => 'Report',
        'billing' => 'Billing',
        'general' => 'General',
    ];

    protected $fillable = ['partner_id', 'campaign_id', 'subject', 'category', 'priority', 'status', 'created_by'];

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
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
}
