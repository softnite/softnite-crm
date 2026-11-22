<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Group;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Departments (Sales, Support …): their agents in ringing order, and what happens when nobody answers. */
class GroupController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Groups', [
            'departments' => Group::with('users:id,name')
                ->orderBy('name')
                ->get()
                ->map(
                    fn (Group $group) => [
                        ...$group->only(
                            'id',
                            'name',
                            'description',
                            'ring_strategy',
                            'ring_seconds',
                            'no_answer',
                            'fallback_group_id',
                            'sticky_agent',
                        ),
                        'agents' => $group->users->map->only('id', 'name'),
                    ],
                ),
            'agents' => User::where('role', User::AGENT)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'phone_1', 'languages', 'takes_incoming']),
            'ringOptions' => Group::RING,
            'noAnswerOptions' => Group::NO_ANSWER,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $this->saveAgents(Group::create($data), $data['agent_ids']);

        return back()->with('success', __('Department added.'));
    }

    public function update(Request $request, Group $group): RedirectResponse
    {
        $data = $this->validated($request, $group);
        $group->update($data);
        $this->saveAgents($group, $data['agent_ids']);

        return back()->with('success', __('Saved.'));
    }

    public function destroy(Group $group): RedirectResponse
    {
        Group::where('fallback_group_id', $group->id)->update(['no_answer' => 'callback', 'fallback_group_id' => null]);
        $group->delete();

        return back()->with('success', __('Department removed. Its agents are not deleted.'));
    }

    /** The order chosen on the screen is the ringing order. @param int[] $agentIds */
    private function saveAgents(Group $group, array $agentIds): void
    {
        $group
            ->users()
            ->sync(collect($agentIds)->values()->mapWithKeys(fn ($id, $position) => [$id => ['position' => $position]])->all());
    }

    private function validated(Request $request, ?Group $group = null): array
    {
        $data = $request->validate(
            [
                'name' => ['required', 'string', 'max:80', Rule::unique('groups')->ignore($group)],
                'description' => ['nullable', 'string', 'max:255'],
                'ring_strategy' => ['required', Rule::in(array_keys(Group::RING))],
                'ring_seconds' => ['required', 'integer', 'min:5', 'max:120'],
                'no_answer' => ['required', Rule::in(array_keys(Group::NO_ANSWER))],
                'fallback_group_id' => [
                    'nullable',
                    'required_if:no_answer,department',
                    'exists:groups,id',
                    Rule::notIn([$group?->id]),
                ],
                'sticky_agent' => ['required', 'boolean'],
                'agent_ids' => ['present', 'array'],
                'agent_ids.*' => [Rule::exists('users', 'id')->where('role', User::AGENT)],
            ],
            ['fallback_group_id.required_if' => __('Choose the other department.')],
        );
        if ($data['no_answer'] !== 'department') {
            $data['fallback_group_id'] = null;
        }

        return $data;
    }
}
