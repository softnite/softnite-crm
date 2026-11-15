<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Central\Tenant;
use App\Models\Setting;
use App\Services\Leads\FacebookLeadReceiver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Facebook lead forms → /hooks/facebook/{token}
 *   GET   Facebook checks the URL: we echo hub.challenge if hub.verify_token matches the Admin's setting
 *   POST  a new lead: FacebookLeadReceiver fetches the answers and creates the lead
 */
class FacebookWebhookController extends Controller
{
    public function verify(Request $request, string $token): Response
    {
        $tenant = Tenant::where('webhook_token', $token)->firstOrFail();
        $expected = $tenant->run(fn () => Setting::get('facebook_verify_token'));

        $ok = $request->query('hub_mode') === 'subscribe'
            && $expected && hash_equals((string) $expected, (string) $request->query('hub_verify_token'));

        return $ok ? response((string) $request->query('hub_challenge')) : response('Forbidden', 403);
    }

    public function receive(Request $request, string $token, FacebookLeadReceiver $receiver): JsonResponse
    {
        $tenant = Tenant::where('webhook_token', $token)->firstOrFail();
        tenancy()->initialize($tenant);

        return response()->json(['created' => $receiver->receive($request->json()->all())]);
    }
}
