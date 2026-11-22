<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One agent, one day: first and last time seen in the app. */
class Attendance extends Model
{
    protected $fillable = ['user_id', 'date', 'first_in', 'last_out', 'status'];

    protected function casts(): array
    {
        return ['date' => 'date', 'first_in' => 'datetime', 'last_out' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
