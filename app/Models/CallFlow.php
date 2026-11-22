<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * What happens when someone calls an incoming number: welcome → menu → department (App\Services\Calls\CallFlowRunner).
 *
 * menu is a tree:
 *   { "say": "…", "audio": null, "options": [
 *       { "key": "1", "label": "Hindi", "language": "hi", "say": "हिन्दी के लिए 1 दबाएँ", "audio": null,
 *         "action": "department", "group_id": 4, "campaign_id": null, "menu": null },
 *       { "key": "2", "label": "English", "language": "en", "say": "Press 2 for English", "audio": null,
 *         "action": "menu", "group_id": null, "campaign_id": null, "menu": { …the same shape… } } ] }
 *
 * @property ?array $menu
 * @property ?array $hours {"mon": ["10:00", "18:30"], "sun": null}; null = always open
 */
class CallFlow extends Model
{
    /** A menu inside a menu inside a menu: language → department → sub-department. */
    public const MAX_DEPTH = 3;

    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    protected $fillable = [
        'name',
        'welcome_text',
        'welcome_language',
        'welcome_audio',
        'menu',
        'group_id',
        'hours',
        'closed_text',
        'closed_audio',
        'closed_action',
        'is_active',
    ];

    protected function casts(): array
    {
        return ['menu' => 'array', 'hours' => 'array', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Group, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Group::class, 'group_id');
    }

    /** @return HasMany<VirtualNumber, $this> */
    public function numbers(): HasMany
    {
        return $this->hasMany(VirtualNumber::class);
    }

    public function hasMenu(): bool
    {
        return ! empty($this->menu['options']);
    }

    public function isOpenAt(Carbon $time): bool
    {
        if (! $this->hours) {
            return true;
        }
        $day = $this->hours[self::DAYS[$time->dayOfWeekIso - 1]] ?? null;

        return is_array($day) && count($day) === 2 && $time->format('H:i') >= $day[0] && $time->format('H:i') < $day[1];
    }
}
