<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A holiday given to one agent (Admin → Assign holiday).
 *
 * @property Carbon $date
 */
class AgentHoliday extends Model
{
    protected $fillable = ['user_id', 'date', 'name'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    /** @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
