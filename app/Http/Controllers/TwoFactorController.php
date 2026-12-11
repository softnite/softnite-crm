<?php

namespace App\Http\Controllers;

use App\Support\TrustedDevices;
use App\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * 2-step verification.
 *   challenge / verify   after the password: type the 6-digit code from the phone (or a recovery code)
 *   answerTrust          the question after the code: trust this computer for 30 days?
 *   start / confirm      My account → switch on (needs the password): scan the QR, type one code to prove it works,
 *                        keep the recovery codes
 *   disable              My account → switch off (needs the password)
 *   forgetDevices        My account → every trusted computer must log in again
 */
class TwoFactorController extends Controller
{
    public function challenge(Request $request): Response|RedirectResponse
    {
        if ($request->session()->get('two_factor_passed') || ! TwoFactor::enabled($request->user())) {
            return redirect($request->user()->homeUrl());
        }

        return Inertia::render('auth/TwoFactor');
    }

    public function verify(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $user = $request->user();
        if (! TwoFactor::verify($user, $data['code'])) {
            throw ValidationException::withMessages(['code' => __('This code is not right. Try the newest code from your app.')]);
        }
        $request->session()->put('two_factor_passed', true);
        TrustedDevices::offer();

        return redirect()->intended($user->homeUrl());
    }

    /** Answer to "Trust this computer?" — only possible right after a correct code. */
    public function answerTrust(Request $request): RedirectResponse
    {
        abort_unless(TrustedDevices::pendingOffer() !== null, 403);
        TrustedDevices::answered();
        if ($request->boolean('trust')) {
            TrustedDevices::remember($request, $request->user()->scope(), $request->user()->id);

            return back()->with('success', __('This computer is trusted for 30 days.'));
        }

        return back();
    }

    /**
     * Step 1 of switching on: a new secret (kept in the session until confirmed) and its QR. Asks for the password, like
     * switching off: else someone at a computer left logged in could put the login on their own phone and lock the
     * owner out (gap list fault 2, 11 Dec 2026).
     */
    public function start(Request $request): RedirectResponse
    {
        // Already on: switching off first asks for the password, so a found open screen cannot move it to another phone.
        abort_if(TwoFactor::enabled($request->user()), 403, __('Switch 2-step verification off first.'));
        $request->validate(['current_password' => ['required', 'current_password']]);
        $secret = TwoFactor::newSecret();
        $request->session()->put('two_factor_setup', $secret);

        return back()->with('twoFactorSetup', ['qr' => TwoFactor::qr($request->user(), $secret), 'secret' => $secret]);
    }

    public function confirm(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:10']]);
        $secret = (string) $request->session()->get('two_factor_setup');
        if ($secret === '' || ! TwoFactor::checkCode($secret, $request->input('code'))) {
            throw ValidationException::withMessages([
                'code' => __('This code is not right. Scan the QR again and type the newest code.'),
            ]);
        }
        $codes = TwoFactor::enable($request->user(), $secret);
        $request->session()->forget('two_factor_setup');
        $request->session()->put('two_factor_passed', true);

        return back()->with('success', __('2-step verification is on.'))->with('recoveryCodes', $codes);
    }

    public function disable(Request $request): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        TwoFactor::disable($request->user());

        return back()->with('success', __('2-step verification is off.'));
    }

    public function forgetDevices(Request $request): RedirectResponse
    {
        $user = $request->user();
        TrustedDevices::forgetUser($user->scope(), $user->id);
        TrustedDevices::forget($request);

        return back()->with('success', __('All trusted computers removed. They will ask for login again.'));
    }
}
