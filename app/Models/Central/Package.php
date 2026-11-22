<?php

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A plan that Master Admin sells to Admins: agent limit, numbers included, recording days, features, and prices:
 *   price_per_agent / price_per_ai_agent              ₹ per human / AI agent per month (renewal bill)
 *   price_per_minute_human / price_per_minute_ai      ₹ per talk minute, human / AI agent calls (from the wallet)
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

    protected $fillable = [
        'name',
        'price_per_agent',
        'price_per_ai_agent',
        'price_per_minute_human',
        'price_per_minute_ai',
        'max_agents',
        'included_incoming',
        'included_outgoing',
        'price_extra_incoming',
        'price_extra_outgoing',
        'recording_days',
        'features',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'features' => 'array',
            'is_active' => 'boolean',
            'price_per_agent' => 'decimal:2',
            'price_per_ai_agent' => 'decimal:2',
            'price_per_minute_human' => 'decimal:2',
            'price_per_minute_ai' => 'decimal:2',
            'price_extra_incoming' => 'decimal:2',
            'price_extra_outgoing' => 'decimal:2',
        ];
    }

    /** @return HasMany<Tenant, $this> */
    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class);
    }

    public function has(string $feature): bool
    {
        return in_array($feature, $this->features ?? [], true);
    }
}
