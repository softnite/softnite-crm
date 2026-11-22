<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** An agent service sold to partners: name and grade come from the agent service, the price is its own. */
class PartnerService extends Model
{
    protected $fillable = ['agent_service_id', 'price'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2'];
    }

    /** @return BelongsTo<AgentService, $this> */
    public function agentService(): BelongsTo
    {
        return $this->belongsTo(AgentService::class);
    }

    /** @return BelongsToMany<Partner, $this> */
    public function partners(): BelongsToMany
    {
        return $this->belongsToMany(Partner::class, 'partner_service');
    }

    /** For dropdowns: name, grade and price together. */
    public function toOption(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->agentService->name,
            'grade' => $this->agentService->grade,
            'price' => (float) $this->price,
        ];
    }
}
