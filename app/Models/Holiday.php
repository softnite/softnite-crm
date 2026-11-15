<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A day the office is closed. */
class Holiday extends Model
{
    protected $fillable = ['date', 'name'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }
}
