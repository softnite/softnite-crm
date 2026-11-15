<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What the agent says in one language, plus common questions and their answers: qa = [{q, a}]. */
class CampaignScript extends Model
{
    protected $fillable = ['campaign_id', 'language', 'script', 'qa'];

    protected function casts(): array
    {
        return ['qa' => 'array'];
    }
}
