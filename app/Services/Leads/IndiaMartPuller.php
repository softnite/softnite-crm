<?php

namespace App\Services\Leads;

use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * IndiaMART "CRM Lead Manager" Pull API.
 * The Admin saves the CRM key (IndiaMART seller panel → Lead Manager → CRM API) in Settings.
 * Every 10 minutes (routes/console.php) we ask for the leads since the last pull.
 * IndiaMART allows one call every 5 minutes and at most 7 days back.
 */
class IndiaMartPuller
{
    public const URL = 'https://mapi.indiamart.com/wservce/crm/crmListing/v2/';

    public function __construct(private LeadIntake $intake) {}

    /** @return int new leads added (0 when no key is saved) */
    public function pull(): int
    {
        $key = Setting::secret('indiamart_crm_key');
        if (! $key) {
            return 0;
        }

        $from = Carbon::parse(Setting::get('indiamart_last_pull', now()->subDay()->toDateTimeString()))->max(now()->subDays(6));
        $to = now();
        $response = Http::timeout(30)->get(self::URL, [
            'glusr_crm_key' => $key,
            'start_time' => $from->format('d-M-Y H:i:s'),
            'end_time' => $to->format('d-M-Y H:i:s'),
        ]);
        if (! $response->ok() || (int) $response->json('CODE') !== 200) {
            Log::warning('IndiaMART pull failed.', ['status' => $response->status(), 'message' => $response->json('MESSAGE')]);

            return 0;
        }

        $added = 0;
        foreach ($response->json('RESPONSE', []) as $row) {
            $lead = $this->intake->add('indiamart', [
                'ref' => $row['UNIQUE_QUERY_ID'] ?? null,
                'name' => $row['SENDER_NAME'] ?? null,
                'phone' => $row['SENDER_MOBILE'] ?? '',
                'email' => $row['SENDER_EMAIL'] ?? null,
                'city' => $row['SENDER_CITY'] ?? null,
                'state' => $row['SENDER_STATE'] ?? null,
                'extra' => [
                    'product' => $row['QUERY_PRODUCT_NAME'] ?? null,
                    'message' => isset($row['QUERY_MESSAGE']) ? strip_tags($row['QUERY_MESSAGE']) : null,
                    'company' => $row['SENDER_COMPANY'] ?? null,
                ],
            ]);
            $added += $lead ? 1 : 0;
        }
        Setting::put('indiamart_last_pull', $to->toDateTimeString());

        return $added;
    }
}
