<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\CallFlowRequest;
use App\Models\CallFlow;
use App\Models\Campaign;
use App\Models\Group;
use App\Models\Setting;
use App\Models\VirtualNumber;
use App\Services\Calls\CallControl;
use App\Services\Calls\CallFlowRunner;
use App\Support\Languages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin → Incoming calls: build what a caller hears (welcome, languages, menu) and which department gets the call,
 * choose the incoming numbers it answers, and try it on the screen.
 */
class CallFlowController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/CallFlows', [
            'flows' => CallFlow::with('numbers:id,number,call_flow_id')->orderBy('name')->get()->map(
                fn (CallFlow $flow) => [
                    'id' => $flow->id,
                    'name' => $flow->name,
                    'is_active' => $flow->is_active,
                    'numbers' => $flow->numbers->pluck('number'),
                    'keys' => collect($flow->menu['options'] ?? [])->map(fn ($option) => "{$option['key']} · {$option['label']}"),
                ],
            ),
            'freeNumbers' => VirtualNumber::usable()->where('direction', 'in')->whereNull('call_flow_id')->pluck('number'),
            'incomingCount' => VirtualNumber::usable()->where('direction', 'in')->count(),
            'departmentCount' => Group::count(),
            'holdAudio' => Setting::get('hold_audio'),
            'holdAudioUrl' => CallControl::holdMusicUrl(),
            'audioBase' => Storage::disk('public')->url(''),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $flow = CallFlow::create($request->validate(['name' => ['required', 'string', 'max:80']]));

        return redirect("/admin/call-flows/{$flow->id}");
    }

    public function show(CallFlow $flow): Response
    {
        $incoming = VirtualNumber::held()->where('direction', 'in')->with('flow:id,name')->orderBy('number')->get();

        return Inertia::render('admin/CallFlowEdit', [
            'flow' => [
                ...$flow->only(
                    'id',
                    'name',
                    'welcome_text',
                    'welcome_language',
                    'welcome_audio',
                    'menu',
                    'group_id',
                    'hours',
                    'closed_text',
                    'closed_audio',
                    'closed_action',
                    'is_active',
                ),
                'number_ids' => $incoming->where('call_flow_id', $flow->id)->pluck('id')->values(),
            ],
            'numbers' => $incoming->map(
                fn (VirtualNumber $n) => [
                    'id' => $n->id,
                    'number' => $n->number,
                    'label' => $n->label,
                    'used_by' => $n->call_flow_id !== $flow->id ? $n->flow?->name : null,
                ],
            ),
            'departments' => Group::withCount('users')->orderBy('name')->get()->map->only('id', 'name', 'users_count'),
            'campaigns' => Campaign::orderBy('name')->get(['id', 'name']),
            'languages' => Languages::options(),
            'audioBase' => Storage::disk('public')->url(''),
            'maxDepth' => CallFlow::MAX_DEPTH,
        ]);
    }

    public function update(CallFlowRequest $request, CallFlow $flow): RedirectResponse
    {
        $flow->update($request->flowData());

        // A number follows one flow: choosing it here takes it from its old flow.
        $numberIds = $request->validated('number_ids');
        VirtualNumber::where('call_flow_id', $flow->id)
            ->whereNotIn('id', $numberIds)
            ->update(['call_flow_id' => null]);
        VirtualNumber::whereIn('id', $numberIds)->update(['call_flow_id' => $flow->id]);

        return back()->with('success', __('Call flow saved.'));
    }

    public function destroy(CallFlow $flow): RedirectResponse
    {
        $flow->delete();

        return redirect('/admin/call-flows')->with('success', __('Call flow deleted.'));
    }

    /** "Try it": the next step for the keys pressed so far, on the saved flow (no real call). */
    public function tryIt(Request $request, CallFlow $flow, CallFlowRunner $runner): JsonResponse
    {
        $data = $request->validate(['keys' => ['nullable', 'string', 'max:20', 'regex:/^[0-9]*$/']]);

        return response()->json($runner->run($flow, (string) ($data['keys'] ?? '')));
    }

    /** Hold music: played to the customer on hold and while a call is transferred, on incoming and outgoing calls. */
    public function holdMusic(Request $request): RedirectResponse
    {
        $data = $request->validate(['path' => ['nullable', 'string', 'max:150']]);
        Setting::put('hold_audio', CallFlowRequest::ownAudio($data['path'] ?? null));

        return back()->with('success', __('Hold music saved.'));
    }

    /** A recorded message for the welcome, a menu or a key, or the hold music. Returns the stored path to save with the flow. */
    public function audio(Request $request): JsonResponse
    {
        $request->validate(['audio' => ['required', 'file', 'mimes:mp3,wav,ogg', 'max:5120']]);
        $file = $request->file('audio');

        return response()->json([
            'path' => $file->storeAs(CallFlowRequest::audioFolder(), Str::random(24).'.'.$file->extension(), 'public'),
        ]);
    }
}
