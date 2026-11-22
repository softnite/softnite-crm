<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Agent app → Profile: name, agent ID, grade and price (read only) and the profile photo. */
class ProfileController extends Controller
{
    public function show(Request $request): Response
    {
        $me = $request->user()->load('agentService', 'partner:id,name');

        return Inertia::render('agent/Profile', [
            'profile' => [
                ...$me->only('name', 'agent_code', 'mobile', 'email'),
                'service' => $me->agentService?->name,
                'grade' => $me->agentService?->grade,
                'price' => $me->agentService ? (float) $me->agentService->price : null,
                'partner' => $me->partner?->name,
            ],
        ]);
    }

    public function photo(Request $request): RedirectResponse
    {
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);
        $me = $request->user();
        if ($me->photo_path) {
            Storage::disk('local')->delete($me->photo_path);
        }
        $me->update(['photo_path' => $request->file('photo')->store('photos/'.tenant('id'), 'local')]);

        return back()->with('success', __('Photo changed.'));
    }

    /** Photo of a person in the same Admin's account. */
    public function showPhoto(User $user): BinaryFileResponse
    {
        abort_unless($user->photo_path && Storage::disk('local')->exists($user->photo_path), 404);

        return response()->file(Storage::disk('local')->path($user->photo_path), ['Cache-Control' => 'private, max-age=3600']);
    }
}
