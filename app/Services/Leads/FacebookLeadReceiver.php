<?php

namespace App\Services\Leads;

use App\Models\DndNumber;
use App\Models\Lead;
use App\Models\Setting;
use App\Support\Languages;
use App\Support\Phone;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Facebook / Instagram lead forms.
 *
 * Facebook only tells us "lead 123 arrived" (leadgen_id). We then ask the Graph API for the form answers
 * using the page access token the Admin saved in Settings, and create the lead (masked for agents as always).
 * The new lead goes to an agent straight away (LeadAssigner).
 */
class FacebookLeadReceiver
{
    public const GRAPH = 'https://graph.facebook.com/v21.0/';

    public function __construct(private LeadAssigner $assigner) {}

    /** @param array $payload  the JSON body Facebook POSTed */
    public function receive(array $payload): int
    {
        $created = 0;
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $leadgenId = $change['value']['leadgen_id'] ?? null;
                $isLead = ($change['field'] ?? null) === 'leadgen' && $leadgenId;
                if ($isLead && ! Lead::where('source', 'facebook')->where('source_ref', $leadgenId)->exists()) {
                    $created += $this->fetchAndCreate((string) $leadgenId) ? 1 : 0;
                }
            }
        }

        return $created;
    }

    private function fetchAndCreate(string $leadgenId): bool
    {
        $token = Setting::secret('facebook_page_token');
        if (! $token) {
            Log::warning('Facebook lead received but no page token is saved in Settings.', ['leadgen_id' => $leadgenId]);

            return false;
        }

        $response = Http::timeout(15)->get(self::GRAPH.$leadgenId, ['access_token' => $token]);
        if (! $response->ok()) {
            Log::warning('Facebook Graph API refused the lead.', ['leadgen_id' => $leadgenId, 'status' => $response->status()]);

            return false;
        }

        // field_data: [{"name": "full_name", "values": ["Ravi"]}, {"name": "phone_number", "values": ["+91…"]}]
        $answers = collect($response->json('field_data', []))->mapWithKeys(
            fn ($f) => [strtolower($f['name'] ?? '') => $f['values'][0] ?? null],
        );

        $phone = Phone::clean($answers['phone_number'] ?? ($answers['phone'] ?? ''));
        $state = $answers['state'] ?? ($answers['province'] ?? null);

        $lead = Lead::create([
            'campaign_id' => Setting::get('facebook_campaign_id'),
            'name' => $answers['full_name'] ?? ($answers['name'] ?? null),
            'phone' => $phone,
            'email' => $answers['email'] ?? null,
            'state' => $state,
            'city' => $answers['city'] ?? null,
            'language' => Languages::forState($state),
            'source' => 'facebook',
            'source_ref' => $leadgenId,
            'is_invalid' => ! Phone::isValid($phone),
            'is_dnd' => DndNumber::where('phone', $phone)->exists(),
            'extra' => $answers
                ->except(['full_name', 'name', 'phone_number', 'phone', 'email', 'state', 'city'])
                ->filter()
                ->all() ?:
                null,
        ]);
        $this->assigner->assign(collect([$lead]));

        return true;
    }
}
