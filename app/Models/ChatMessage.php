<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One chat message from one user to another (agent ↔ Admin / sub-admin).
 *
 * @property int $from_id
 * @property int $to_id
 * @property ?Carbon $read_at
 */
class ChatMessage extends Model
{
    protected $fillable = ['from_id', 'to_id', 'body', 'read_at'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    /** Messages between two people, both directions. */
    public function scopeBetween(Builder $query, int $a, int $b): Builder
    {
        return $query
            ->where(fn ($q) => $q->where('from_id', $a)->where('to_id', $b))
            ->orWhere(fn ($q) => $q->where('from_id', $b)->where('to_id', $a));
    }

    public function toChatArray(int $me): array
    {
        return [
            'id' => $this->id,
            'mine' => $this->from_id === $me,
            'body' => $this->body,
            'at' => $this->created_at?->toIso8601String(),
            'read' => $this->read_at !== null,
        ];
    }
}
