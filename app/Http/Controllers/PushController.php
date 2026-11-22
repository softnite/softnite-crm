<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Services\Alerts\PushSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** The browser asks these to switch phone notifications on or off (resources/js/lib/push.ts). */
class PushController extends Controller
{
    public function key(PushSender $sender): JsonResponse
    {
        return response()->json(['key' => $sender->publicKey()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:1000'],
            'keys.p256dh' => ['required', 'string', 'max:190'],
            'keys.auth' => ['required', 'string', 'max:190'],
        ]);
        if (! PushSubscription::isKnownService($data['endpoint'])) {
            throw ValidationException::withMessages(['endpoint' => __('This browser is not supported.')]);
        }
        PushSubscription::updateOrCreate(
            ['endpoint_hash' => PushSubscription::hash($data['endpoint'])],
            [
                'user_id' => $request->user()->id,
                'endpoint' => $data['endpoint'],
                'public_key' => $data['keys']['p256dh'],
                'auth_token' => $data['keys']['auth'],
            ],
        );

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:1000']]);
        PushSubscription::where('user_id', $request->user()->id)
            ->where('endpoint_hash', PushSubscription::hash($data['endpoint']))
            ->delete();

        return response()->json(['ok' => true]);
    }
}
