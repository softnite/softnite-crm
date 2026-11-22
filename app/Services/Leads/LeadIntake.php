<?php

namespace App\Services\Leads;

use App\Models\DndNumber;
use App\Models\Lead;
use App\Models\Setting;
use App\Support\Languages;
use App\Support\Phone;

/**
 * One door for leads that arrive from outside (IndiaMART, JustDial, Privyr, website forms, Zapier …).
 * Every source class turns its own format into a simple array and calls add():
 *
 *   ['name' => …, 'phone' => …, 'email' => …, 'state' => …, 'city' => …, 'ref' => unique id at the source, 'extra' => […]]
 *
 * add() skips a lead it already has (same source + ref, or same phone in the last 30 days), flags DND / invalid,
 * guesses the language from the state, puts it in the campaign chosen in Settings for that source,
 * and gives it to an agent straight away.
 */
class LeadIntake
{
    public function __construct(private LeadAssigner $assigner) {}

    public function add(string $source, array $data): ?Lead
    {
        $phone = Phone::clean($data['phone'] ?? '');
        $ref = isset($data['ref']) ? (string) $data['ref'] : null;

        $already = Lead::where('source', $source)
            ->where(
                fn ($q) => $q
                    ->when($ref, fn ($w) => $w->where('source_ref', $ref))
                    ->orWhere(fn ($w) => $w->where('phone', $phone)->where('created_at', '>=', now()->subDays(30))),
            )
            ->exists();
        if ($already || $phone === '') {
            return null;
        }

        $state = $data['state'] ?? null;
        $lead = Lead::create([
            'campaign_id' => Setting::get("{$source}_campaign_id") ?? Setting::get('webhook_campaign_id'),
            'name' => $data['name'] ?? null,
            'phone' => $phone,
            'email' => $data['email'] ?? null,
            'state' => $state,
            'city' => $data['city'] ?? null,
            'language' => Languages::find($data['language'] ?? null) ?? Languages::forState($state),
            'source' => $source,
            'source_ref' => $ref,
            'is_invalid' => ! Phone::isValid($phone),
            'is_dnd' => DndNumber::where('phone', $phone)->exists(),
            'extra' => array_filter($data['extra'] ?? []) ?: null,
        ]);
        $this->assigner->assign(collect([$lead->load('campaign')]));

        return $lead;
    }
}
