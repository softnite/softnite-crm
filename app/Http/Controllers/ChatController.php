<?php

namespace App\Http\Controllers;

use App\Models\ChatGroup;
use App\Models\ChatMessage;
use App\Models\Partner;
use App\Models\User;
use App\Services\Alerts\Push;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Chat. One controller for all sides (who may talk to whom: User::canTalkTo; group chats: ChatGroupController):
 *   manager → can chat with every human agent and the other managers
 *   agent   → can chat with the managers and the partner they work for (not with other agents)
 *   partner → can chat with its own agents
 * The screen asks for new messages every few seconds (no websocket server needed).
 */
class ChatController extends Controller
{
    public function index(Request $request): Response
    {
        $me = $request->user();

        return Inertia::render(
            match (true) {
                $me->isAgent() => 'agent/Chat',
                $me->isPartner() => 'partner/Chat',
                default => 'admin/Chat',
            },
            [
                'contacts' => $this->contacts($me),
                // The partner makes group chats with its agents
                ...$me->isPartner() ? $this->groupForm($me->partner) : [],
                'openWith' => $request->integer('with') ?: null,
            ],
        );
    }

    /** Contact list with unread counts — also polled by the screen. */
    public function contactsJson(Request $request): JsonResponse
    {
        return response()->json(['contacts' => $this->contacts($request->user())]);
    }

    /** Messages with one person. ?after=<id> returns only newer ones (for polling). Opening marks them read. */
    public function thread(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        abort_unless($me->canTalkTo($user), 403);

        $messages = ChatMessage::between($me->id, $user->id)
            ->when($request->integer('after'), fn ($q, $after) => $q->where('id', '>', $after))
            ->latest('id')
            ->limit(100)
            ->get()
            ->reverse()
            ->values();

        ChatMessage::where('from_id', $user->id)
            ->where('to_id', $me->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['messages' => $messages->map(fn (ChatMessage $m) => $m->toChatArray($me->id))]);
    }

    public function send(Request $request, User $user, Push $push): JsonResponse
    {
        $me = $request->user();
        abort_unless($me->canTalkTo($user), 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);

        $message = ChatMessage::create(['from_id' => $me->id, 'to_id' => $user->id, 'body' => trim($data['body'])]);
        $push->later($user, $me->name, Str::limit($message->body, 120), $user->homeUrl()."/chat?with={$me->id}");

        return response()->json(['message' => $message->toChatArray($me->id)]);
    }

    /** How many chat messages are waiting for this user (badge in the menu). */
    public static function unreadFor(User $user): int
    {
        $groups = $user->partner_id ? ChatGroup::of($user)->get() : collect();

        return ChatMessage::where('to_id', $user->id)->whereNull('read_at')->count() +
            $groups->sum(fn (ChatGroup $group) => $group->unreadFor($user));
    }

    private function contacts(User $me): Collection
    {
        $people = User::where('id', '!=', $me->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'agent_kind', 'agent_code', 'partner_id', 'status', 'is_active'])
            ->filter(fn (User $other) => $me->canTalkTo($other));

        $unread = ChatMessage::where('to_id', $me->id)
            ->whereNull('read_at')
            ->selectRaw('from_id, count(*) as n')
            ->groupBy('from_id')
            ->pluck('n', 'from_id');
        $last = ChatMessage::where(fn ($q) => $q->where('from_id', $me->id)->orWhere('to_id', $me->id))
            ->selectRaw('CASE WHEN from_id = ? THEN to_id ELSE from_id END as other_id, max(created_at) as last_at', [$me->id])
            ->groupBy('other_id')
            ->pluck('last_at', 'other_id');

        return $people
            ->toBase()
            ->map(
                fn (User $u) => [
                    'id' => $u->id,
                    'group' => false,
                    'name' => $u->name,
                    'role' => $u->role,
                    'code' => $u->agent_code,
                    'status' => $u->status,
                    'unread' => (int) ($unread[$u->id] ?? 0),
                    'last_at' => $last[$u->id] ?? '',
                ],
            )
            ->concat($this->groups($me))
            ->sortByDesc('last_at')
            ->values();
    }

    /** Group chats this person is in. */
    private function groups(User $me): Collection
    {
        return ChatGroup::of($me)->withMax('messages', 'created_at')->get()->toBase()->map(
            fn (ChatGroup $group) => [
                'id' => $group->id,
                'group' => true,
                'name' => $group->name,
                'role' => 'group',
                'code' => null,
                'status' => null,
                'unread' => $group->unreadFor($me),
                'last_at' => (string) $group->getAttribute('messages_max_created_at'),
            ],
        );
    }

    private function groupForm(Partner $partner): array
    {
        return [
            'groups' => ChatGroup::where('partner_id', $partner->id)->with('members:id,role')->orderBy('name')->get()->map(
                fn (ChatGroup $group) => [
                    'id' => $group->id,
                    'name' => $group->name,
                    'agent_ids' => $group->members->where('role', User::AGENT)->pluck('id')->values(),
                ],
            ),
            'agents' => $partner
                ->agents()
                ->where('is_active', true)
                ->orderBy('name')
                ->get()
                ->map(fn (User $agent) => ['id' => $agent->id, 'name' => $agent->name, 'hint' => $agent->agent_code]),
        ];
    }
}
