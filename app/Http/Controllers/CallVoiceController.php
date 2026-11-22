<?php

namespace App\Http\Controllers;

use App\Models\CallLog;
use App\Models\CallVoice;
use App\Models\Lead;
use App\Models\User;
use App\Services\Ai\RecordingVoice;
use App\Services\Ai\Sarvam;
use App\Support\Languages;
use App\Support\Menus;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * A call recording in another language, for the Admin (menu "Calls") and for the partner whose call it is.
 * The screen asks show() every few seconds until the status is "done" or "failed".
 */
class CallVoiceController extends Controller
{
    public function ask(Request $request, CallLog $call, RecordingVoice $recordings): JsonResponse
    {
        $this->authorizeCall($request->user(), $call);
        $data = $request->validate(['language' => ['required', Rule::in(Languages::codes())]]);
        if (! Sarvam::isReady()) {
            return response()->json(['message' => __('This service is not set up yet. Please contact Softnite.')], 422);
        }
        try {
            return $this->answer($recordings->ask($call, $data['language']));
        } catch (DomainException $e) {
            return response()->json(['message' => __($e->getMessage())], 402);
        }
    }

    /** Languages that are ready (free), and for the Admin the price of one more. */
    public function price(Request $request, CallLog $call, RecordingVoice $recordings): JsonResponse
    {
        $this->authorizeCall($request->user(), $call);

        return response()->json([
            'ready' => CallVoice::where('call_log_id', $call->id)->where('status', 'done')->pluck('language'),
            'price' => $request->user()->isManager() ? $recordings->price($call) : null,
        ]);
    }

    public function show(Request $request, CallLog $call, string $language, RecordingVoice $recordings): JsonResponse
    {
        return $this->answer($recordings->next($this->voice($request, $call, $language)));
    }

    public function audio(Request $request, CallLog $call, string $language): BinaryFileResponse
    {
        $voice = $this->voice($request, $call, $language);
        abort_unless($voice->audio_path && Storage::disk('local')->exists($voice->audio_path), 404);

        return response()->file(Storage::disk('local')->path($voice->audio_path), ['Content-Type' => 'audio/mpeg']);
    }

    private function voice(Request $request, CallLog $call, string $language): CallVoice
    {
        $this->authorizeCall($request->user(), $call);

        return CallVoice::where('call_log_id', $call->id)->where('language', $language)->firstOrFail();
    }

    private function answer(CallVoice $voice): JsonResponse
    {
        return response()->json([
            'status' => $voice->status,
            'lines' => $voice->lines,
            'audio' => $voice->audio_path ? "/call-voices/{$voice->call_log_id}/{$voice->language}/audio" : null,
            'error' => $voice->error ? __($voice->error) : null,
        ]);
    }

    private function authorizeCall(User $user, CallLog $call): void
    {
        abort_unless($call->safeRecordingUrl() !== null, 404);
        $allowed = $user->isPartner()
            ? Lead::forPartner($user->partner)->whereKey($call->lead_id)->exists()
            : $user->isManager() && Menus::allows($user, 'calls');
        abort_unless($allowed, 403);
    }
}
