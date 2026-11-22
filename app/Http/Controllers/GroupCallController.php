<?php

namespace App\Http\Controllers;

use App\Models\ChatGroup;
use App\Models\GroupCall;
use App\Models\User;
use App\Services\Video\GroupCalls;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Group video calls; asked by the browser (resources/js/lib/groupCall.ts).
 *   partner   calls one of its chat groups, or chosen agents of its own
 *   manager   calls chosen agents and managers
 *   agent     joins calls it is invited to
 */
class GroupCallController extends Controller
{
    public function __construct(private GroupCalls $calls) {}

    public function start(Request $request): JsonResponse
    {
        $me = $request->user();
        abort_if($me->isAgent(), 403);
        $data = $request->validate([
            'group_id' => ['nullable', 'integer'],
            'user_ids' => ['required_without:group_id', 'array'],
            'user_ids.*' => ['integer'],
        ]);
        $group = isset($data['group_id']) ? ChatGroup::of($me)->findOrFail($data['group_id']) : null;
        $people = $group ? $this->members($group, $me) : $this->chosen($data['user_ids'], $me);
        $this->checkCount($people);
        if ($reason = $this->calls->cannotStartReason()) {
            return response()->json(['message' => __($reason)], 402);
        }
        $title = $group->name ?? $people->pluck('name')->take(3)->implode(', ');
        $call = $this->calls->start($me, mb_substr($title, 0, 80), $people, $group);

        return response()->json(['id' => $call->id, 'title' => $call->title]);
    }

    public function join(Request $request, GroupCall $call): JsonResponse
    {
        try {
            return response()->json($this->calls->join($call, $request->user()) + ['title' => $call->title]);
        } catch (DomainException $e) {
            return response()->json(['message' => __($e->getMessage())], 409);
        }
    }

    public function seen(Request $request, GroupCall $call): JsonResponse
    {
        $call = $this->calls->seen($call, $request->user());

        return response()->json(['open' => $call->isOpen(), 'reason' => $call->end_reason]);
    }

    public function leave(Request $request, GroupCall $call): JsonResponse
    {
        $this->calls->leave($call, $request->user());

        return response()->json(['ok' => true]);
    }

    public function decline(Request $request, GroupCall $call): JsonResponse
    {
        $this->calls->decline($call, $request->user());

        return response()->json(['ok' => true]);
    }

    /** @return Collection<int, User> */
    private function members(ChatGroup $group, User $me): Collection
    {
        return $group->members()->where('users.id', '!=', $me->id)->where('is_active', true)->get()->toBase();
    }

    /** @return Collection<int, User> */
    private function chosen(array $ids, User $me): Collection
    {
        $people = User::whereKey($ids)->get()->toBase();
        abort_unless($people->every(fn (User $person) => $me->canTalkTo($person)), 403);

        return $people;
    }

    private function checkCount(Collection $people): void
    {
        $most = (int) config('crm.video.group_max') - 1;
        if ($people->isEmpty() || $people->count() > $most) {
            throw ValidationException::withMessages([
                'user_ids' => __('Choose 1 to :count people.', ['count' => $most]),
            ]);
        }
    }
}
