<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A client company the call center works for. Its logins (role partner) see only its own data. */
class Partner extends Model
{
    protected $fillable = ['code', 'name', 'contact_person', 'mobile', 'email', 'gstin', 'pan', 'address', 'pincode', 'state', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    /** People of the partner company who log in to the portal. */
    public function logins(): HasMany
    {
        return $this->hasMany(User::class)->where('role', User::PARTNER);
    }

    /** Agents who work for this partner. */
    public function agents(): HasMany
    {
        return $this->hasMany(User::class)->where('role', User::AGENT);
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(PartnerService::class, 'partner_service');
    }

    public function numbers(): HasMany
    {
        return $this->hasMany(VirtualNumber::class)->whereNull('released_at');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
