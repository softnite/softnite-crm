<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Central\Tenant;
use App\Models\Setting;
use App\Services\Leads\FacebookLeadReceiver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Facebook lead forms → /hooks/facebook/{token}
 *   GET   Facebook checks the URL: we echo hub.challenge if hub.verify_token matches the Admin's setting
 *   POST  a new lead: only accepted when Facebook's signature (X-Hub-Signature-256, made with the Admin's
 *         App Secret) is correct — so nobody else can push fake leads. Then FacebookLeadReceiver creates the lead.
 */
class FacebookWebhookController extends Controller
{
    public function verify(Request $request, string $token): Response
    {
        $tenant = Tenant::where('webhook_token', $token)->firstOrFail();
        $expected = $tenant->run(fn () => Setting::get('facebook_verify_token'));

        // PHP turns "hub.mode" into "hub_mode"; accept both spellings.
        $mode = $request->query('hub_mode') ?? $request->query('hub.mode');
        $given = $request->query('hub_verify_token') ?? $request->query('hub.verify_token');
        $challenge = $request->query('hub_challenge') ?? $request->query('hub.challenge');

        $ok = $mode === 'subscribe' && $expected && hash_equals((string) $expected, (string) $given);

        return $ok ? response((string) $challenge) : response('Forbidden', 403);
    }

    public function receive(Request $request, string $token, FacebookLeadReceiver $receiver): JsonResponse
    {
        $tenant = Tenant::where('webhook_token', $token)->firstOrFail();
        tenancy()->initialize($tenant);

        if (
            ! self::signatureIsValid(
                $request->getContent(),
                (string) $request->header('X-Hub-Signature-256'),
                Setting::secret('facebook_app_secret'),
            )
        ) {
            Log::warning('Facebook webhook refused: missing App Secret or wrong signature.', ['tenant' => $tenant->id]);

            return response()->json(['status' => 'forbidden'], 403);
        }

        return response()->json(['created' => $receiver->receive($request->json()->all())]);
    }

    /** Facebook sends "sha256=" + HMAC-SHA256 of the raw body, keyed with the App Secret. */
    public static function signatureIsValid(string $body, string $header, ?string $appSecret): bool
    {
        if (! $appSecret || ! str_starts_with($header, 'sha256=')) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $body, $appSecret), substr($header, 7));
    }
}
