<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CallFlow;
use App\Models\Group;
use App\Models\VirtualNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin → Virtual numbers: the numbers Softnite gave this Admin (the Admin cannot add its own).
 * An incoming number follows a call flow, or rings one department. Agents get their numbers on the Agents screen.
 */
class NumberController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Numbers', [
            'numbers' => VirtualNumber::held()
                ->with('agents:id,name')
                ->orderBy('direction')
                ->orderBy('number')
                ->get()
                ->map(
                    fn (VirtualNumber $n) => $n->only(
                        'id',
                        'number',
                        'direction',
                        'label',
                        'group_id',
                        'call_flow_id',
                        'is_active',
                    ) + ['agents' => $n->agents->pluck('name')],
                ),
            'departments' => Group::orderBy('name')->get(['id', 'name']),
            'flows' => CallFlow::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, VirtualNumber $number): RedirectResponse
    {
        abort_if($number->released_at !== null, 404);
        $number->update(
            $request->validate([
                'label' => ['nullable', 'string', 'max:80'],
                'group_id' => ['nullable', 'exists:groups,id'],
                'call_flow_id' => ['nullable', 'exists:call_flows,id'],
            ]),
        );

        return back()->with('success', __('Saved.'));
    }
}
