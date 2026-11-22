<?php

namespace App\Http\Controllers;

use App\Models\Central\TrustedDevice;
use App\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** "My account": everyone can change their own password, switch 2-step verification on / off and forget trusted computers. */
class AccountController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();
        $page = match (true) {
            $user->isMaster() => 'master/Account',
            $user->isAgent() => 'agent/Account',
            $user->isPartner() => 'partner/Account',
            default => 'admin/Account',
        };

        return Inertia::render($page, [
            'twoFactor' => TwoFactor::enabled($user),
            'trustedComputers' => TrustedDevice::where('scope', $user->scope())
                ->where('user_id', $user->id)
                ->where('expires_at', '>', now())
                ->count(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);
        $user = $request->user();
        $user->update(['password' => $data['password']]);
        if ($user->must_change_password) {
            $user->forceFill(['must_change_password' => false])->save();
        }

        return back()->with('success', __('Password changed.'));
    }
}
