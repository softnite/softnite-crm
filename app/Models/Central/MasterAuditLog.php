<?php

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/** What Master Admin did — e.g. "login_as" an Admin. Never edited or deleted. */
class MasterAuditLog extends Model
{
    use CentralConnection;

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'tenant_id', 'action', 'details', 'ip'];

    public static function record(string $action, ?string $tenantId = null, ?string $details = null): void
    {
        static::create([
            'user_id' => session('impersonator_id') ?? auth()->id(),
            'tenant_id' => $tenantId,
            'action' => $action,
            'details' => $details,
            'ip' => request()->ip(),
        ]);
    }
}
