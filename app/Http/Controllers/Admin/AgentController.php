<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Central\LoginDirectory;
use App\Models\Group;
use App\Models\User;
use App\Models\VirtualNumber;
use App\Services\Billing\AgentBilling;
use App\Support\Languages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * People of this Admin: agents (human or AI) and sub-admins.
 * An agent needs at least 2 phone numbers (the operator rings them) and the languages they speak.
 * Only the Admin can add or change sub-admins.
 */
class AgentController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Agents', [
            'people' => User::where('role', '!=', User::ADMIN)->with('groups:id,name', 'numbers:id,number,direction')->orderBy('role')->orderBy('name')->get()
                ->map(fn (User $u) => [
                    ...$u->only(['id', 'name', 'email', 'agent_code', 'role', 'agent_kind', 'languages', 'phone_1', 'phone_2',
                        'takes_incoming', 'takes_outgoing', 'locale', 'status', 'is_active', 'payroll_by']),
                    'last_seen_at' => $u->last_seen_at?->toIso8601String(),
                    'group_ids' => $u->groups->pluck('id'),
                    'groups' => $u->groups->pluck('name'),
                    'number_ids' => $u->numbers->pluck('id'),
                    'numbers' => $u->numbers->map->only('number', 'direction'),
                ]),
            'groups' => Group::orderBy('name')->get(['id', 'name']),
            // Only the numbers Softnite gave this Admin
            'numbers' => VirtualNumber::usable()->orderBy('number')->get(['id', 'number', 'direction', 'label']),
            'languages' => Languages::options(),
            'agentLimit' => tenant()->package?->max_agents,
            'canManageSubAdmins' => request()->user()->isAdmin(),
        ]);
    }

    public function store(Request $request, AgentBilling $billing): RedirectResponse
    {
        $data = $this->validated($request);
        $this->checkAgentLimit($data);

        $user = User::create($data + ['status' => 'offline']);
        $user->groups()->sync($data['group_ids'] ?? []);
        $user->numbers()->sync($data['number_ids'] ?? []);
        // Wallet billing: the agent's first month is taken from the wallet now (on hold if the wallet cannot pay).
        $paid = $billing->startMonth($user);

        return back()->with($paid ? 'success' : 'error', $paid
            ? "{$user->name} added. Login ID: ".($user->agent_code ?? $user->email)
            : __(':name added, but the wallet balance is too low for the first month — the agent can log in after a recharge.', ['name' => $user->name]));
    }

    public function update(Request $request, User $user, AgentBilling $billing): RedirectResponse
    {
        abort_if($user->role === User::ADMIN, 403);
        $data = $this->validated($request, $user);
        if (empty($data['password'])) {
            unset($data['password']);
        }
        if ($data['is_active'] && ! $user->is_active) {
            $this->checkAgentLimit($data);
        }

        $switchedOn = $data['is_active'] && ! $user->is_active;
        $user->update($data);
        $user->groups()->sync($data['group_ids'] ?? []);
        $user->numbers()->sync($data['number_ids'] ?? []);
        // Switched on again → a new month from the wallet (switching off gives unused days back tonight).
        if ($switchedOn && ! ($user->billed_until && $user->billed_until->gte(today()))) {
            $billing->startMonth($user);
        }

        return back()->with('success', 'Saved.');
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $isAgent = $request->input('role') === User::AGENT;
        $rolesAllowed = $request->user()->isAdmin() ? [User::AGENT, User::SUB_ADMIN] : [User::AGENT];

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'role' => ['required', Rule::in($rolesAllowed)],
            'email' => [Rule::requiredIf(! $isAgent), 'nullable', 'email', 'max:150', Rule::unique('users')->ignore($user)],
            'agent_code' => [Rule::requiredIf($isAgent), 'nullable', 'alpha_dash:ascii', 'max:30', Rule::unique('users')->ignore($user)],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:6'],
            'agent_kind' => ['required', Rule::in(['human', 'ai'])],
            'languages' => [Rule::requiredIf($isAgent), 'array'],
            'languages.*' => [Rule::in(Languages::codes())],
            'phone_1' => [Rule::requiredIf($isAgent && $request->input('agent_kind') === 'human'), 'nullable', 'digits:10'],
            'phone_2' => [Rule::requiredIf($isAgent && $request->input('agent_kind') === 'human'), 'nullable', 'digits:10', 'different:phone_1'],
            'takes_incoming' => ['boolean'],
            'takes_outgoing' => ['boolean'],
            'locale' => ['required', Rule::in(Languages::codes())],
            'is_active' => ['boolean'],
            'group_ids' => ['array'],
            'group_ids.*' => ['exists:groups,id'],
            'number_ids' => ['array'],
            'number_ids.*' => [Rule::in(VirtualNumber::usable()->pluck('id'))],
        ], [
            'phone_2.required' => 'An agent needs two phone numbers.',
            'number_ids.*.in' => __('Choose only numbers Softnite gave you.'),
        ]);

        // A login ID must also be free across all Admins (one login page for everyone).
        foreach (['email', 'agent_code'] as $field) {
            $value = $data[$field] ?? null;
            if ($value && $value !== $user?->{$field} && LoginDirectory::tenantFor($value)) {
                throw ValidationException::withMessages([$field => 'This login is already used. Choose another one.']);
            }
        }
        $data['agent_code'] = isset($data['agent_code']) ? strtoupper($data['agent_code']) : null;
        $data['is_active'] = (bool) ($data['is_active'] ?? true);

        return $data;
    }

    /** The package decides how many active agents an Admin may have. */
    private function checkAgentLimit(array $data): void
    {
        $limit = tenant()->package?->max_agents;
        if ($data['role'] !== User::AGENT || $limit === null) {
            return;
        }
        if (User::where('role', User::AGENT)->where('is_active', true)->count() >= $limit) {
            throw ValidationException::withMessages(['name' => "Your package allows $limit active agents. Ask Softnite to upgrade."]);
        }
    }
}
