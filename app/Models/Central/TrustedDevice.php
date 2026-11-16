<?php

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A computer someone chose to trust for 30 days ("Trust this computer"). Only the sha256 of the cookie is kept.
 * Managed by App\Support\TrustedDevices.
 *
 * @property Carbon $expires_at
 */
class TrustedDevice extends Model
{
    use CentralConnection;

    protected $fillable = ['token_hash', 'scope', 'user_id', 'device', 'ip', 'last_used_at', 'expires_at'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime', 'expires_at' => 'datetime'];
    }
}
