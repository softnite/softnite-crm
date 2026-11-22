<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A client company the call center works for. Its logins (role partner) see only its own data. */
class Partner extends Model
{
    protected $fillable = [
        'code',
        'name',
        'contact_person',
        'mobile',
        'email',
        'gstin',
        'pan',
        'address',
        'pincode',
        'state',
        'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return HasMany<Campaign, $this> */
    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    /**
     * People of the partner company who log in to the portal.
     *
     * @return HasMany<User, $this>
     */
    public function logins(): HasMany
    {
        return $this->hasMany(User::class)->where('role', User::PARTNER);
    }

    /**
     * Agents who work for this partner.
     *
     * @return HasMany<User, $this>
     */
    public function agents(): HasMany
    {
        return $this->hasMany(User::class)->where('role', User::AGENT);
    }

    /** @return BelongsToMany<PartnerService, $this> */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(PartnerService::class, 'partner_service');
    }

    /** @return HasMany<VirtualNumber, $this> */
    public function numbers(): HasMany
    {
        return $this->hasMany(VirtualNumber::class)->whereNull('released_at');
    }

    /** @return HasMany<Ticket, $this> */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
