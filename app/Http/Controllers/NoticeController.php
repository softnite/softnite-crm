<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Notices (announcements). One controller for both sides:
 *   manager → writes a notice for all agents or one group, sees how many have read it, can delete it
 *   agent   → sees notices meant for them; opening the list marks them read
 */
class NoticeController extends Controller
{
    public function index(Request $request): Response
    {
        $me = $request->user();

        if ($me->isAgent()) {
            $notices = Notice::for($me)->with('author:id,name')->latest('id')->limit(50)->get();
            $readIds = $me->belongsToMany(Notice::class, 'notice_reads')->pluck('notices.id');
            $unread = $notices->pluck('id')->diff($readIds);
            $me->belongsToMany(Notice::class, 'notice_reads')->syncWithoutDetaching(
                $unread->mapWithKeys(fn ($id) => [$id => ['read_at' => now()]])->all(),
            );

            return Inertia::render('agent/Notices', [
                'notices' => $notices->map(
                    fn (Notice $n) => [
                        'id' => $n->id,
                        'title' => $n->title,
                        'body' => $n->body,
                        'important' => $n->is_important,
                        'by' => $n->author?->name,
                        'at' => $n->created_at?->toIso8601String(),
                        'new' => $unread->contains($n->id),
                    ],
                ),
            ]);
        }

        $agents = User::where('role', User::AGENT)->where('is_active', true)->count();

        return Inertia::render('admin/Notices', [
            'notices' => Notice::with(['group:id,name', 'author:id,name'])
                ->withCount('readers')
                ->latest('id')
                ->paginate(30)
                ->through(
                    fn (Notice $n) => [
                        'id' => $n->id,
                        'title' => $n->title,
                        'body' => $n->body,
                        'important' => $n->is_important,
                        'group' => $n->group?->name,
                        'by' => $n->author?->name,
                        'at' => $n->created_at?->toIso8601String(),
                        'read' => $n->readers_count,
                    ],
                ),
            'groups' => Group::orderBy('name')->get(['id', 'name']),
            'agentCount' => $agents,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'group_id' => ['nullable', 'exists:groups,id'],
            'is_important' => ['boolean'],
        ]);
        Notice::create([...$data, 'created_by' => $request->user()->id]);

        return back()->with('success', __('Notice sent to agents.'));
    }

    public function destroy(Notice $notice): RedirectResponse
    {
        $notice->delete();

        return back()->with('success', __('Notice deleted.'));
    }

    /** Unread notices for one agent (badge in the agent app). */
    public static function unreadFor(User $agent): int
    {
        return Notice::for($agent)->whereDoesntHave('readers', fn ($q) => $q->where('users.id', $agent->id))->count();
    }
}
