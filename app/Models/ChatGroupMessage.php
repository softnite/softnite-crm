<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One message in a group chat. */
class ChatGroupMessage extends Model
{
    protected $fillable = ['chat_group_id', 'from_id', 'body'];

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_id');
    }

    public function toChatArray(int $me): array
    {
        return [
            'id' => $this->id,
            'mine' => $this->from_id === $me,
            'from' => $this->sender?->name,
            'body' => $this->body,
            'at' => $this->created_at?->toIso8601String(),
            'read' => false,
        ];
    }
}
