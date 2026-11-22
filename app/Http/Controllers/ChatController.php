<?php

namespace App\Http\Controllers;

use App\Models\ChatMessage;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Chat between agents and their Admin / sub-admins. One controller for both sides:
 *   manager → can chat with every human agent and the other managers
 *   agent   → can chat with the managers only (not with other agents)
 * The screen asks for new messages every few seconds (no websocket server needed).
 */
class ChatController extends Controller
{
    public function index(Request $request): Response
    {
        $me = $request->user();

        return Inertia::render($me->isAgent() ? 'agent/Chat' : 'admin/Chat', [
            'contacts' => $this->contacts($me),
            'openWith' => $request->integer('with') ?: null,
        ]);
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
        abort_unless($this->canChat($me, $user), 403);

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

    public function send(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        abort_unless($this->canChat($me, $user), 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);

        $message = ChatMessage::create(['from_id' => $me->id, 'to_id' => $user->id, 'body' => trim($data['body'])]);

        return response()->json(['message' => $message->toChatArray($me->id)]);
    }

    /** How many chat messages are waiting for this user (badge in the menu). */
    public static function unreadFor(User $user): int
    {
        return ChatMessage::where('to_id', $user->id)->whereNull('read_at')->count();
    }

    private function canChat(User $me, User $other): bool
    {
        if ($me->id === $other->id || ! $other->is_active) {
            return false;
        }

        // At least one side must be a manager, and nobody chats with partners or AI agents.
        return ($me->isManager() || $other->isManager()) && ! $other->isPartner() && $other->agent_kind !== 'ai';
    }

    private function contacts(User $me): Collection
    {
        $people = User::where('id', '!=', $me->id)
            ->where('is_active', true)
            ->when(
                $me->isAgent(),
                fn ($q) => $q->whereIn('role', [User::ADMIN, User::SUB_ADMIN]),
                fn ($q) => $q
                    ->whereIn('role', [User::ADMIN, User::SUB_ADMIN, User::AGENT])
                    ->where(fn ($q) => $q->whereNull('agent_kind')->orWhere('agent_kind', '!=', 'ai')),
            )
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'agent_code', 'status']);

        $unread = ChatMessage::where('to_id', $me->id)
            ->whereNull('read_at')
            ->selectRaw('from_id, count(*) as n')
            ->groupBy('from_id')
            ->pluck('n', 'from_id');
        $last = ChatMessage::where(fn ($q) => $q->where('from_id', $me->id)->orWhere('to_id', $me->id))
            ->selectRaw('CASE WHEN from_id = ? THEN to_id ELSE from_id END as other_id, max(id) as last_id', [$me->id])
            ->groupBy('other_id')
            ->pluck('last_id', 'other_id');

        return $people
            ->map(
                fn (User $u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'role' => $u->role,
                    'code' => $u->agent_code,
                    'status' => $u->status,
                    'unread' => (int) ($unread[$u->id] ?? 0),
                    'last_id' => (int) ($last[$u->id] ?? 0),
                ],
            )
            ->sortByDesc('last_id')
            ->values();
    }
}
