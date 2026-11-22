<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Central\Tenant;
use App\Services\Calls\CallRecorder;
use App\Telephony\OperatorRegistry;
use App\Telephony\SenderCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The operator tells us about a call: /hooks/{operator}/{token}/{event}
 *   1. sender IP must be in the allow-list (SenderCheck)
 *   2. {token} finds the Admin and opens their database
 *   3. the operator class reads the request; CallRecorder saves it
 * We always answer quickly with a small JSON, as operators retry on errors.
 */
class OperatorWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        string $operator,
        string $token,
        string $event,
        OperatorRegistry $operators,
        CallRecorder $recorder,
    ): JsonResponse {
        if (! SenderCheck::allows($request)) {
            return response()->json(['status' => 'forbidden'], 403);
        }

        $tenant = Tenant::where('webhook_token', $token)->first();
        if (! $tenant || ! in_array($operator, $operators->keys(), true)) {
            return response()->json(['status' => 'unknown'], 404);
        }

        tenancy()->initialize($tenant);
        $driver = $operators->get($operator);
        $call = $recorder->record($driver->parse($request, $event), $driver->payload($request), $request->ip());

        return response()->json(['status' => 'ok', 'id' => $call->id]);
    }
}
