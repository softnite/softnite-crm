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

    /** Language picked on the login page (before anyone is logged in). */
    public function language(Request $request): RedirectResponse
    {
        $code = (string) $request->input('locale');
        if (Languages::isValid($code)) {
            $request->session()->put('locale', $code);
        }

        return back();
    }
}
