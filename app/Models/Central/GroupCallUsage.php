<?php

namespace App\Models\Central;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/** Minutes of group video calls of one Admin in one month; every person in a call counts (as LiveKit counts). */
class GroupCallUsage extends Model
{
    use CentralConnection;

    protected $table = 'group_call_usage';

    protected $fillable = ['tenant_id', 'month', 'person_minutes'];

    public static function add(string $tenantId, int $minutes): void
    {
        static::firstOrCreate(['tenant_id' => $tenantId, 'month' => now()->format('Y-m')])->increment('person_minutes', $minutes);
    }

    /** Of all Admins together: they share Softnite's LiveKit plan. */
    public static function thisMonth(): int
    {
        return (int) static::where('month', now()->format('Y-m'))->sum('person_minutes');
    }
}
