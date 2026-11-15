<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** "Join us" form from the public website: someone wants to work as an agent, or a company wants service. */
class Signup extends Model
{
    protected $fillable = ['type', 'name', 'mobile', 'email', 'city', 'company', 'languages', 'message', 'status'];

    protected function casts(): array
    {
        return ['languages' => 'array'];
    }
}
