<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** "My account": everyone (Master Admin, Admin, sub-admin, partner, agent) can change their own password. */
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

        return Inertia::render($page);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);
        $request->user()->update(['password' => $data['password']]);

        return back()->with('success', __('Password changed.'));
    }
}
