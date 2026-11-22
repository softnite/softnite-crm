<?php

namespace App\Services\Reports;

use App\Models\Lead;
use App\Models\Partner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Results of a partner's leads, one row per agent and campaign, each status with its percentage.
 *   out  leads the agent calls       in  callers (leads with source "incoming")
 */
class LeadResults
{
    public const STATUSES = [
        'out' => ['qualified', 'reschedule', 'not_interested', 'feedback', 'not_connected', 'not_answered'],
        'in' => ['qualified', 'reschedule', 'not_interested', 'feedback', 'not_connected'],
    ];

    public function summary(Partner $partner, string $direction, array $filters): Collection
    {
        return $this->query($partner, $direction, $filters)
            ->with('agent:id,name,agent_code', 'campaign:id,name,group_id', 'campaign.group:id,name')
            ->get(['id', 'status', 'assigned_to', 'campaign_id'])
            ->groupBy(fn (Lead $lead) => "{$lead->assigned_to}-{$lead->campaign_id}")
            ->map(function (Collection $leads) use ($direction) {
                $first = $leads->first();
                $total = $leads->count();

                return [
                    'agent_id' => $first->assigned_to,
                    'agent' => $first->agent?->name ?? '—',
                    'agent_code' => $first->agent?->agent_code,
                    'campaign_id' => $first->campaign_id,
                    'campaign' => $first->campaign?->name ?? '—',
                    'group' => $first->campaign?->group?->name ?? '—',
                    'total' => $total,
                    'statuses' => collect(self::STATUSES[$direction])->mapWithKeys(function (string $status) use (
                        $leads,
                        $total,
                    ) {
                        $count = $leads->where('status', $status)->count();

                        return [$status => ['count' => $count, 'percent' => round(($count * 100) / $total, 1)]];
                    }),
                ];
            })
            ->sortBy('agent')
            ->values();
    }

    /** The leads behind one number of the summary. */
    public function leads(Partner $partner, string $direction, array $filters): Builder
    {
        return $this->query($partner, $direction, $filters)
            ->with('agent:id,name,agent_code', 'campaign:id,name', 'calls.quality')
            ->latest('id');
    }

    private function query(Partner $partner, string $direction, array $filters): Builder
    {
        return Lead::forPartner($partner)
            ->where('is_dnd', false)
            ->where('is_invalid', false)
            ->where('source', $direction === 'in' ? '=' : '!=', 'incoming')
            ->whereNotNull('assigned_to')
            ->when($filters['agent_id'] ?? null, fn ($q, $id) => $q->where('assigned_to', $id))
            ->when($filters['campaign_id'] ?? null, fn ($q, $id) => $q->where('campaign_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->whereDate('updated_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->whereDate('updated_at', '<=', $to));
    }
}
