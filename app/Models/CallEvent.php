<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A raw webhook exactly as the operator sent it — kept so problems can be checked later. */
class CallEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['call_log_id', 'event', 'payload', 'ip', 'received_at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'received_at' => 'datetime'];
    }
}
