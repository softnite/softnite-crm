<?php

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * "Which Admin database does this login belong to?"
 * One row per email / agent ID of every Admin's users, so everyone uses the same login page.
 * Kept in sync automatically when a user is saved or deleted (see App\Models\User::booted).
 */
class LoginDirectory extends Model
{
    use CentralConnection;

    protected $table = 'login_directory';

    protected $fillable = ['login', 'tenant_id'];

    public static function point(string $login, string $tenantId): void
    {
        static::updateOrCreate(['login' => mb_strtolower(trim($login))], ['tenant_id' => $tenantId]);
    }

    public static function forget(?string $login): void
    {
        if ($login) {
            static::where('login', mb_strtolower(trim($login)))->delete();
        }
    }

    public static function tenantFor(string $login): ?string
    {
        return static::where('login', mb_strtolower(trim($login)))->value('tenant_id');
    }
}
