<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A page of the Admin's public website (home, services, about, contact). Body is plain text. */
class SitePage extends Model
{
    protected $fillable = ['slug', 'title', 'body', 'is_published', 'sort'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean'];
    }
}
