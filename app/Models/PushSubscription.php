<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One phone or browser that gets notifications even when the app is closed (App\Services\Alerts\Push). */
class PushSubscription extends Model
{
    /** Push services of Chrome / Android, Firefox, Safari / iPhone and Edge. The server never posts anywhere else. */
    private const HOSTS = ['fcm.googleapis.com', 'push.services.mozilla.com', 'push.apple.com', 'notify.windows.com'];

    protected $fillable = ['user_id', 'endpoint', 'endpoint_hash', 'public_key', 'auth_token'];

    public static function hash(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }

    public static function isKnownService(string $endpoint): bool
    {
        $host = parse_url($endpoint, PHP_URL_HOST);
        if (! str_starts_with($endpoint, 'https://') || ! $host) {
            return false;
        }
        foreach (self::HOSTS as $known) {
            if ($host === $known || str_ends_with($host, ".$known")) {
                return true;
            }
        }

        return false;
    }
}
