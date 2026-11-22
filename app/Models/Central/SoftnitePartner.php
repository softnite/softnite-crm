<?php

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/** A Softnite partner (reseller / referrer) who brings Admins. Picked on each Admin in Master → Admins. */
class SoftnitePartner extends Model
{
    use CentralConnection;

    protected $fillable = ['name', 'contact_person', 'mobile', 'email', 'city', 'notes', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return HasMany<Tenant, $this> */
    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class, 'softnite_partner_id');
    }
}
