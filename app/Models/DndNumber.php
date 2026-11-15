<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** "Do not call" list. A lead whose number is here is flagged DND and never given to an agent. */
class DndNumber extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['phone', 'reason'];
}
