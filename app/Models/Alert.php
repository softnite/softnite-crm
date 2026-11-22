<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One notification for one person. Written by App\Services\Alerts\Alerts.
 *
 * @property int $user_id
 * @property string $kind leads | payslip | training | leave | idle | missed_call | missed_callback | callback_due
 * @property string $text English text with :placeholders, translated when shown
 * @property ?array $params
 * @property ?Carbon $read_at
 */
class Alert extends Model
{
    protected $fillable = ['user_id', 'kind', 'text', 'params', 'url', 'ref', 'read_at'];

    protected function casts(): array
    {
        return ['params' => 'array', 'read_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeUnread(Builder $query): void
    {
        $query->whereNull('read_at');
    }

    public function toListArray(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'text' => __($this->text, $this->params ?? []),
            'url' => $this->url,
            'new' => $this->read_at === null,
            'at' => $this->created_at?->toIso8601String(),
        ];
    }
}
