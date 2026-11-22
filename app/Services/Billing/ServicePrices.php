<?php

namespace App\Services\Billing;

use App\Models\Central\PlatformSetting;
use App\Models\Central\Tenant;

/**
 * Prices of the services that cost Softnite money at another company, counted the way that company counts:
 *   group video   ₹ per person and started minute (LiveKit)
 *   recording     ₹ per started minute of the recording, once for each language (Sarvam)
 * The Master Admin sets them in Paid services; an Admin can have its own price (Admins → Wallet).
 */
class ServicePrices
{
    public const GROUP_VIDEO = 'price_group_video';

    public const RECORDING = 'price_recording';

    /** The price for all Admins without their own. */
    public static function general(string $service): float
    {
        return (float) PlatformSetting::get($service, 0);
    }

    public static function of(Tenant $tenant, string $service): float
    {
        $own = $tenant->getAttribute($service);

        return $own !== null ? (float) $own : self::general($service);
    }
}
