<?php

namespace App\Http\Controllers;

use App\Models\ChatGroup;
use App\Models\ChatGroupMessage;
use App\Services\Alerts\Push;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Group chats. The partner makes, changes and deletes groups with its own agents;
 * every member (partner and agents) reads and writes messages.
 */
class ChatGroupController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $group = ChatGroup::create(['partner_id' => $request->user()->partner_id, 'name' => $data['name']]);
        $group->setMembers($data['agent_ids']);

        return back()->with('success', __('Saved'));
    }

    public function update(Request $request, ChatGroup $group): RedirectResponse
    {
        abort_unless($group->partner_id === $request->user()->partner_id, 404);
        $data = $this->validated($request);
        $group->update(['name' => $data['name']]);
        $group->setMembers($data['agent_ids']);

        return back()->with('success', __('Saved'));
    }

    public function destroy(Request $request, ChatGroup $group): RedirectResponse
    {
        abort_unless($group->partner_id === $request->user()->partner_id, 404);
        $group->delete();

        return back()->with('success', __('Group deleted.'));
    }

    /** ?after=<id> returns only newer messages (for polling). Opening marks them read. */
    public function thread(Request $request, ChatGroup $group): JsonResponse
    {
        $me = $request->user();
        abort_unless($group->has($me), 403);
        $messages = $group
            ->messages()
            ->with('sender:id,name')
            ->when($request->integer('after'), fn ($q, $after) => $q->where('id', '>', $after))
            ->latest('id')
            ->limit(100)
            ->get()
            ->reverse()
            ->values();
        if ($last = $messages->last()) {
            $group->markRead($me, $last->id);
        }

        return response()->json(['messages' => $messages->map(fn (ChatGroupMessage $m) => $m->toChatArray($me->id))]);
    }

    public function send(Request $request, ChatGroup $group, Push $push): JsonResponse
    {
        $me = $request->user();
        abort_unless($group->has($me), 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $message = $group->messages()->create(['from_id' => $me->id, 'body' => trim($data['body'])]);
        foreach ($group->members()->where('users.id', '!=', $me->id)->where('is_active', true)->get() as $member) {
            $push->later($member, "{$group->name} - {$me->name}", Str::limit($message->body, 120), $member->homeUrl().'/chat');
        }

        return response()->json(['message' => $message->toChatArray($me->id)]);
    }

    /** @return array{name: string, agent_ids: int[]} */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'agent_ids' => ['required', 'array', 'min:1'],
            'agent_ids.*' => ['integer', Rule::in($request->user()->partner->agents()->pluck('users.id'))],
        ]);
    }
}
