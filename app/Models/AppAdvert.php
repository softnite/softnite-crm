<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * A banner picture or a small video on the agent app's home screen. The Admin manages them.
 *
 * @property string $kind image | video
 */
class AppAdvert extends Model
{
    protected $fillable = ['title', 'kind', 'path', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::deleted(fn (AppAdvert $advert) => Storage::disk('local')->delete($advert->path));
    }

    public function toListArray(): array
    {
        return $this->only('id', 'title', 'kind', 'is_active') + ['url' => "/adverts/{$this->id}"];
    }
}
