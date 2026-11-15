<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Group;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Teams of agents (Sales, Support …). */
class GroupController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Groups', [
            'groups' => Group::withCount('users')->with('users:id,name')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Group::create($request->validate([
            'name' => ['required', 'string', 'max:80', 'unique:groups'],
            'description' => ['nullable', 'string', 'max:255'],
        ]));

        return back()->with('success', 'Group added.');
    }

    public function update(Request $request, Group $group): RedirectResponse
    {
        $group->update($request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('groups')->ignore($group)],
            'description' => ['nullable', 'string', 'max:255'],
        ]));

        return back()->with('success', 'Saved.');
    }

    public function destroy(Group $group): RedirectResponse
    {
        $group->delete();

        return back()->with('success', 'Group removed. Its agents are not deleted.');
    }
}
