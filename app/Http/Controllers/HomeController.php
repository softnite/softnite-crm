<?php

namespace App\Http\Controllers;

use App\Support\Languages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    /** "/" → the logged-in person's home, or the login page. */
    public function __invoke(Request $request): RedirectResponse
    {
        return redirect($request->user()?->homeUrl() ?? '/login');
    }

    /**
     * Change the app language. English is the default; anyone can switch.
     *   not logged in / Master Admin → remembered in the session
     *   Admin, sub-admin, agent      → saved on the user (users.locale), so it stays on every device
     */
    public function language(Request $request): RedirectResponse
    {
        $code = (string) $request->input('locale');
        if (Languages::isValid($code)) {
            $request->session()->put('locale', $code);
            if (tenancy()->initialized && $request->user()) {
                $request->user()->update(['locale' => $code]);
            }
        }

        return back();
    }
}
