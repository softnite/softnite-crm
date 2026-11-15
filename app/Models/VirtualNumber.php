<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A number given by the operator (e.g. the main incoming number). Calls on it belong to its group. */
class VirtualNumber extends Model
{
    protected $fillable = ['number', 'label', 'group_id', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }
}
