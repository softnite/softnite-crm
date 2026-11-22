<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A kind of agent work, e.g. "Tele sales", grade A, ₹18,000 a month. Locked while an agent has it or it is sold to partners. */
class AgentService extends Model
{
    protected $fillable = ['name', 'grade', 'price'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2'];
    }

    /** @return HasMany<User, $this> */
    public function agents(): HasMany
    {
        return $this->hasMany(User::class)->where('role', User::AGENT);
    }

    /** @return HasMany<PartnerService, $this> */
    public function partnerServices(): HasMany
    {
        return $this->hasMany(PartnerService::class);
    }
}
