<?php

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * Softnite's own settings (central database), set by the Master Admin in Billing settings:
 * seller details for GST bills and Softnite's Razorpay keys. Secrets are stored encrypted.
 */
class PlatformSetting extends Model
{
    use CentralConnection;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['key', 'value', 'is_secret'];

    public static function get(string $key, mixed $default = null): mixed
    {
        $row = static::find($key);
        if (! $row || $row->value === null || $row->value === '') {
            return $default;
        }

        return $row->is_secret ? decrypt($row->value) : $row->value;
    }

    public static function put(string $key, mixed $value, bool $secret = false): void
    {
        static::updateOrCreate(
            ['key' => $key],
            [
                'value' => $value === null || $value === '' ? null : ($secret ? encrypt((string) $value) : (string) $value),
                'is_secret' => $secret,
            ],
        );
    }
}
