<?php

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A plan that Master Admin sells to Admins: agent limit, number limit, recording days, features, price.
 *
 * features: list of keys from Package::FEATURES.
 */
class Package extends Model
{
    use CentralConnection;

    public const FEATURES = [
        'incoming' => 'Incoming calls & IVR',
        'outgoing' => 'Outgoing calling (leads)',
        'facebook' => 'Facebook lead forms',
        'quality' => 'Call quality scoring',
        'reports' => 'Reports',
    ];

    protected $fillable = ['name', 'price_per_agent', 'max_agents', 'max_numbers', 'recording_days', 'features', 'is_active'];

    protected function casts(): array
    {
        return ['features' => 'array', 'is_active' => 'boolean', 'price_per_agent' => 'decimal:2'];
    }

    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class);
    }

    public function has(string $feature): bool
    {
        return in_array($feature, $this->features ?? [], true);
    }
}
