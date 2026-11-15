<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One Available / Break / Offline period of an agent (ended_at is empty while it is still going on). */
class AgentStatusLog extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'status', 'started_at', 'ended_at'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ended_at' => 'datetime'];
    }
}
