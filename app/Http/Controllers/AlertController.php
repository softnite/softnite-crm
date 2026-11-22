<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Notifications of an agent or a partner login. Opening the list marks them read. */
class AlertController extends Controller
{
    public function index(Request $request): Response
    {
        $me = $request->user();
        $alerts = Alert::where('user_id', $me->id)->latest('id')->limit(100)->get()->map->toListArray();
        Alert::where('user_id', $me->id)
            ->unread()
            ->update(['read_at' => now()]);

        return Inertia::render($me->isAgent() ? 'agent/Alerts' : 'partner/Alerts', ['alerts' => $alerts]);
    }
}
