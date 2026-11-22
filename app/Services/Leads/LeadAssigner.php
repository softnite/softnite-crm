<?php

namespace App\Services\Leads;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Gives leads to agents.
 *
 * Rule for each lead:
 *   1. agents who can take outgoing calls, are active, and (if the lead has a campaign with a group) are in that group
 *   2. of those, prefer agents who speak the lead's language
 *   3. pick the one with the fewest open leads right now (that keeps it round-robin and fair)
 * DND and invalid leads are never given out.
 */
class LeadAssigner
{
    /** Open-lead count per agent id, kept up to date while assigning a batch. */
    private array $load = [];

    /** @param Collection<int, Lead> $leads  @return int how many were assigned */
    public function assign(Collection $leads): int
    {
        $this->loadCounts();
        $count = 0;

        foreach ($leads as $lead) {
            if ($lead->is_dnd || $lead->is_invalid || $lead->assigned_to) {
                continue;
            }
            $agent = $this->pickAgentFor($lead);
            if (! $agent) {
                continue;
            }
            $lead->update(['assigned_to' => $agent->id]);
            $lead->log('assigned', note: "Assigned to {$agent->name}");
            $this->load[$agent->id] = ($this->load[$agent->id] ?? 0) + 1;
            $count++;
        }

        return $count;
    }

    public function pickAgentFor(Lead $lead): ?User
    {
        if (! $this->load) {
            $this->loadCounts();
        }

        $agents = User::where('role', User::AGENT)
            ->where('is_active', true)
            ->where('takes_outgoing', true)
            // A partner's campaign is worked by the partner's own agents, when it has any
            ->when($this->partnerWithAgents($lead), fn ($q, $partnerId) => $q->where('partner_id', $partnerId))
            ->when($lead->campaign?->group_id, fn ($q, $groupId) => $q->whereHas('groups', fn ($g) => $g->whereKey($groupId)))
            ->get();

        $speakers = $lead->language ? $agents->filter(fn (User $a) => $a->speaks($lead->language)) : collect();
        $pool = $speakers->isNotEmpty() ? $speakers : $agents;

        return $pool->sortBy(fn (User $a) => [$this->load[$a->id] ?? 0, $a->id])->first();
    }

    private function partnerWithAgents(Lead $lead): ?int
    {
        $partnerId = $lead->campaign?->partner_id;

        return $partnerId && User::where('role', User::AGENT)->where('partner_id', $partnerId)->exists() ? $partnerId : null;
    }

    /** Move leads to another agent (or several leads at once). */
    public function transfer(Collection $leads, User $to, ?string $note = null): int
    {
        foreach ($leads as $lead) {
            $from = $lead->agent?->name ?? 'nobody';
            $lead->update(['assigned_to' => $to->id]);
            $lead->log('transferred', note: trim("From {$from} to {$to->name}. ".($note ?? '')));
        }

        return $leads->count();
    }

    private function loadCounts(): void
    {
        $this->load = Lead::workable()
            ->whereNotNull('assigned_to')
            ->selectRaw('assigned_to, count(*) as open')
            ->groupBy('assigned_to')
            ->pluck('open', 'assigned_to')
            ->map(fn ($n) => (int) $n)
            ->all();
    }
}
