<?php

namespace App\Telephony;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Operator webhooks are accepted only from the addresses in VI_ALLOWED_IPS (.env).
 * With an empty list only a local / test computer is accepted, never the live server.
 */
class SenderCheck
{
    public static function allows(Request $request): bool
    {
        $allowed = config('crm.vi_allowed_ips');
        $ok = $allowed ? in_array($request->ip(), $allowed, true) : ! app()->isProduction();
        if (! $ok) {
            Log::warning('Operator webhook refused.', ['ip' => $request->ip(), 'list_empty' => ! $allowed]);
        }

        return $ok;
    }
}
