<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Central\Tenant;
use App\Services\Calls\CallControl;
use App\Services\Calls\CallFlowRunner;
use App\Support\Phone;
use App\Telephony\SenderCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * An operator's IVR asks what to do next: /hooks/ivr/{token}?number=…&caller=…&keys=…
 * Asked when the call comes in (no keys) and again after every key. The answer is CallFlowRunner's step as JSON.
 * Only from the operator's servers, because the answer has the agents' phone numbers.
 */
class IvrWebhookController extends Controller
{
    public function __invoke(Request $request, string $token, CallFlowRunner $runner): JsonResponse
    {
        if (! SenderCheck::allows($request)) {
            return response()->json(['step' => 'none'], 403);
        }
        $tenant = Tenant::where('webhook_token', $token)->first();
        if (! $tenant || ! $tenant->isUsable()) {
            return response()->json(['step' => 'none'], 404);
        }
        tenancy()->initialize($tenant);

        return response()->json(
            ['hold_audio' => CallControl::holdMusicUrl()] +
                $runner->next(
                    Phone::clean((string) $request->input('number')),
                    (string) $request->input('keys'),
                    Phone::clean((string) $request->input('caller')) ?: null,
                ),
        );
    }
}
