<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Central\Tenant;
use App\Models\Setting;
use App\Services\Leads\LeadIntake;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Leads pushed to us by other services. {token} = the Admin's secret webhook token.
 *
 *   /hooks/justdial/{token}   JustDial lead push (GET or POST: leadid, name, mobile, email, city, area, category …)
 *   /hooks/google/{token}     Google Ads lead form (JSON with user_column_data; checked with the Admin's Google key)
 *   /hooks/leads/{token}      anything else — Privyr, Zapier, website forms … (JSON or form:
 *                             name, phone / mobile, email, city, state, language, source, ref)
 */
class LeadWebhookController extends Controller
{
    public function justdial(Request $request, string $token, LeadIntake $intake): JsonResponse
    {
        $this->openAdmin($token);
        $f = $request->all();

        $lead = $intake->add('justdial', [
            'ref' => $f['leadid'] ?? null,
            'name' => trim(($f['prefix'] ?? '').' '.($f['name'] ?? '')),
            'phone' => $f['mobile'] ?? ($f['phone'] ?? ''),
            'email' => $f['email'] ?? null,
            'city' => $f['city'] ?? null,
            'extra' => ['area' => $f['area'] ?? null, 'category' => $f['category'] ?? null, 'branch' => $f['brancharea'] ?? null],
        ]);

        // JustDial expects the word RECEIVED back.
        return response()->json(['status' => 'RECEIVED', 'created' => (bool) $lead]);
    }

    public function generic(Request $request, string $token, LeadIntake $intake): JsonResponse
    {
        $this->openAdmin($token);
        $f = $request->all();
        $source = in_array($f['source'] ?? '', ['privyr', 'website', 'zapier'], true) ? $f['source'] : 'webhook';

        $lead = $intake->add($source, [
            'ref' => $f['ref'] ?? ($f['id'] ?? null),
            'name' => $f['name'] ?? ($f['full_name'] ?? null),
            'phone' => $f['phone'] ?? ($f['mobile'] ?? ($f['phone_number'] ?? '')),
            'email' => $f['email'] ?? null,
            'city' => $f['city'] ?? null,
            'state' => $f['state'] ?? null,
            'language' => $f['language'] ?? null,
            'extra' => collect($f)
                ->except([
                    'name',
                    'full_name',
                    'phone',
                    'mobile',
                    'phone_number',
                    'email',
                    'city',
                    'state',
                    'language',
                    'source',
                    'ref',
                    'id',
                ])
                ->filter(fn ($v) => is_scalar($v))
                ->take(20)
                ->all(),
        ]);

        return response()->json(['status' => 'ok', 'created' => (bool) $lead]);
    }

    /**
     * Google Ads lead form extension. Google sends the "key" the Admin typed in Google Ads (google_key);
     * it must match Settings → Google key, otherwise the lead is refused.
     */
    public function google(Request $request, string $token, LeadIntake $intake): JsonResponse
    {
        $this->openAdmin($token);
        $saved = (string) Setting::secret('google_lead_key');
        abort_unless($saved !== '' && hash_equals($saved, (string) $request->input('google_key')), 403);

        // user_column_data: [{column_id: "FULL_NAME", string_value: "…"}, …]
        $col = collect($request->input('user_column_data', []))->mapWithKeys(
            fn ($c) => [strtoupper((string) ($c['column_id'] ?? '')) => (string) ($c['string_value'] ?? '')],
        );
        $name = $col['FULL_NAME'] ?? trim(($col['FIRST_NAME'] ?? '').' '.($col['LAST_NAME'] ?? ''));

        $lead = $intake->add('google', [
            'ref' => $request->input('lead_id'),
            'name' => $name ?: null,
            'phone' => $col['PHONE_NUMBER'] ?? '',
            'email' => $col['EMAIL'] ?? null,
            'city' => $col['CITY'] ?? null,
            'state' => $col['REGION'] ?? null,
            'extra' => ['google_campaign' => $request->input('campaign_id'), 'test' => $request->boolean('is_test') ? 'yes' : null] +
                $col
                    ->except(['FULL_NAME', 'FIRST_NAME', 'LAST_NAME', 'PHONE_NUMBER', 'EMAIL', 'CITY', 'REGION'])
                    ->take(15)
                    ->all(),
        ]);

        return response()->json(['status' => 'ok', 'created' => (bool) $lead]);
    }

    private function openAdmin(string $token): void
    {
        tenancy()->initialize(Tenant::where('webhook_token', $token)->where('status', 'active')->firstOrFail());
    }
}
