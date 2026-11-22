<?php

namespace App\Models;

use App\Support\Phone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One notification sent (or not) from the Admin's WhatsApp number. Written by App\Services\WhatsApp\WhatsAppAlerts. */
class WhatsAppMessage extends Model
{
    protected $table = 'whatsapp_messages';

    protected $fillable = ['user_id', 'phone', 'kind', 'text', 'status', 'meta_id', 'error'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function toListArray(): array
    {
        return [
            'id' => $this->id,
            'to' => $this->user?->name,
            'phone' => Phone::mask($this->phone),
            'text' => $this->text,
            'status' => $this->status,
            'error' => $this->error,
            'at' => $this->created_at?->toIso8601String(),
        ];
    }
}
