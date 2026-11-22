<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ArrayExport;
use App\Http\Controllers\Controller;
use App\Models\AgentService;
use App\Models\Central\LoginDirectory;
use App\Models\Group;
use App\Models\User;
use App\Models\VirtualNumber;
use App\Services\Agents\AgentDetails;
use App\Services\Billing\AgentBilling;
use App\Services\Numbers\NumberShare;
use App\Support\Languages;
use App\Support\Menus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * People of this Admin: agents (human or AI) and sub-admins.
 * An agent needs at least 2 phone numbers (the operator rings them) and the languages they speak.
 * Only the Admin can add or change sub-admins.
 */
class AgentController extends Controller
{
    public function index(AgentDetails $details, NumberShare $numbers): Response
    {
        return Inertia::render('admin/Agents', [
            'people' => User::whereIn('role', [User::AGENT, User::SUB_ADMIN])
                ->with('groups:id,name', 'numbers:id,number,direction', 'agentService', 'salaryProfile', 'partner:id,name,code')
                ->orderBy('role')
                ->orderBy('name')
                ->get()
                ->map(
                    fn (User $u) => [
                        ...$u->only([
                            'id',
                            'name',
                            'email',
                            'agent_code',
                            'role',
                            'agent_kind',
                            'languages',
                            'phone_1',
                            'phone_2',
                            'takes_incoming',
                            'takes_outgoing',
                            'locale',
                            'status',
                            'is_active',
                            'payroll_by',
                        ]),
                        'last_seen_at' => $u->last_seen_at?->toIso8601String(),
                        'group_ids' => $u->groups->pluck('id'),
                        'groups' => $u->groups->pluck('name'),
                        'number_ids' => $u->numbers->pluck('id'),
                        'numbers' => $u->numbers->map->only('number', 'direction'),
                        'menus' => $u->menus ?? [],
                        'partner' => $u->partner?->name,
                        'details' => $details->forForm($u),
                    ],
                ),
            'groups' => Group::orderBy('name')->get(['id', 'name']),
            // Only the numbers Softnite gave this Admin; one that is with somebody else cannot be chosen
            'numbers' => $numbers->options(),
            'services' => AgentService::orderBy('name')
                ->orderBy('grade')
                ->get(['id', 'name', 'grade', 'price']),
            'menus' => Menus::options(),
            'states' => array_values(config('crm.gst_states')),
            'languages' => Languages::options(),
            'agentLimit' => tenant()->package?->max_agents,
            'canManageSubAdmins' => request()->user()->isAdmin(),
        ]);
    }

    public function store(Request $request, AgentBilling $billing, AgentDetails $details, NumberShare $numbers): RedirectResponse
    {
        $data = $this->validated($request);
        $this->checkAgentLimit($data);

        $user = DB::connection('tenant')->transaction(function () use ($data, $details, $numbers) {
            $user = User::create($this->loginFields($data) + ['status' => 'offline']);
            $this->saveRest($user, $data, $details, $numbers);

            return $user;
        });
        // Wallet billing: the agent's first month is taken from the wallet now (on hold if the wallet cannot pay).
        $paid = $billing->startMonth($user);

        return back()->with(
            $paid ? 'success' : 'error',
            $paid
                ? "{$user->name} added. Login ID: ".($user->agent_code ?? $user->email)
                : __(
                    ':name added, but the wallet balance is too low for the first month — the agent can log in after a recharge.',
                    ['name' => $user->name],
                ),
        );
    }

    public function update(
        Request $request,
        User $user,
        AgentBilling $billing,
        AgentDetails $details,
        NumberShare $numbers,
    ): RedirectResponse {
        abort_unless(in_array($user->role, [User::AGENT, User::SUB_ADMIN], true), 403);
        abort_if($user->role === User::SUB_ADMIN && ! $request->user()->isAdmin(), 403);
        $data = $this->validated($request, $user);
        if (empty($data['password'])) {
            unset($data['password']);
        }
        if ($data['is_active'] && ! $user->is_active) {
            $this->checkAgentLimit($data);
        }

        $switchedOn = $data['is_active'] && ! $user->is_active;
        DB::connection('tenant')->transaction(function () use ($user, $data, $details, $numbers) {
            $user->update($this->loginFields($data));
            $this->saveRest($user, $data, $details, $numbers);
        });
        // Switched on again → a new month from the wallet (switching off gives unused days back tonight).
        if ($switchedOn && ! ($user->billed_until && $user->billed_until->gte(today()))) {
            $billing->startMonth($user);
        }

        return back()->with('success', 'Saved.');
    }

    public function export(AgentDetails $details): BinaryFileResponse
    {
        $rows = User::where('role', User::AGENT)
            ->with('numbers', 'agentService', 'salaryProfile', 'partner', 'groups')
            ->orderBy('name')
            ->get()
            ->map(function (User $u) use ($details) {
                $d = $details->forForm($u);

                return [
                    $u->agent_code,
                    $u->name,
                    $d['mobile'],
                    $u->email,
                    $d['address'],
                    $d['pincode'],
                    $d['state'],
                    $d['aadhaar_end'],
                    $d['pan'],
                    $d['bank_name'],
                    $d['account_end'],
                    $d['ifsc'],
                    implode(', ', $u->languages ?? []),
                    $d['service'],
                    $d['grade'],
                    $d['price'],
                    $u->numbers->pluck('number')->implode(', '),
                    $u->phone_1,
                    $u->phone_2,
                    $u->partner?->name,
                    $u->groups->pluck('name')->implode(', '),
                    $u->is_active ? 'Active' : 'Off',
                ];
            })
            ->all();

        return Excel::download(
            new ArrayExport(
                [
                    'Agent ID',
                    'Name',
                    'Mobile',
                    'Email',
                    'Address',
                    'PIN code',
                    'State',
                    'Aadhaar',
                    'PAN',
                    'Bank',
                    'Account',
                    'IFSC',
                    'Languages',
                    'Service',
                    'Grade',
                    'Price',
                    'Virtual numbers',
                    'Phone 1',
                    'Phone 2',
                    'Partner',
                    'Departments',
                    'Status',
                ],
                $rows,
            ),
            'agents.xlsx',
        );
    }

    /** Fields of the login itself; details, departments and numbers are saved by saveRest(). */
    private function loginFields(array $data): array
    {
        return array_diff_key($data, AgentDetails::RULES, array_flip(['group_ids', 'number_ids']));
    }

    private function saveRest(User $user, array $data, AgentDetails $details, NumberShare $numbers): void
    {
        $user->groups()->sync($data['group_ids'] ?? []);
        $numbers->giveToAgent($user, $data['number_ids'] ?? []);
        if ($user->role === User::AGENT) {
            $details->save($user, $data);
        } else {
            $user->update(['mobile' => $data['mobile'] ?? null]);
        }
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $isAgent = $request->input('role') === User::AGENT;
        $rolesAllowed = $request->user()->isAdmin() ? [User::AGENT, User::SUB_ADMIN] : [User::AGENT];

        $data = $request->validate(
            [
                'name' => ['required', 'string', 'max:120'],
                'role' => ['required', Rule::in($rolesAllowed)],
                'email' => [Rule::requiredIf(! $isAgent), 'nullable', 'email', 'max:150', Rule::unique('users')->ignore($user)],
                'agent_code' => [
                    Rule::requiredIf($isAgent),
                    'nullable',
                    'alpha_dash:ascii',
                    'max:30',
                    Rule::unique('users')->ignore($user),
                ],
                'password' => [$user ? 'nullable' : 'required', 'string', 'min:6'],
                'agent_kind' => ['required', Rule::in(['human', 'ai'])],
                'languages' => [Rule::requiredIf($isAgent), 'array'],
                'languages.*' => [Rule::in(Languages::codes())],
                'phone_1' => [Rule::requiredIf($isAgent && $request->input('agent_kind') === 'human'), 'nullable', 'digits:10'],
                'phone_2' => [
                    Rule::requiredIf($isAgent && $request->input('agent_kind') === 'human'),
                    'nullable',
                    'digits:10',
                    'different:phone_1',
                ],
                'takes_incoming' => ['boolean'],
                'takes_outgoing' => ['boolean'],
                'locale' => ['required', Rule::in(Languages::codes())],
                'is_active' => ['boolean'],
                'group_ids' => ['array'],
                'group_ids.*' => ['exists:groups,id'],
                'menus' => ['array'],
                'menus.*' => [Rule::in(array_keys(Menus::ALL))],
                ...AgentDetails::RULES,
                'number_ids' => ['array'],
                'number_ids.*' => [Rule::in(VirtualNumber::usable()->pluck('id'))],
            ],
            [
                'phone_2.required' => 'An agent needs two phone numbers.',
                'number_ids.*.in' => __('Choose only numbers Softnite gave you.'),
            ],
        );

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
            throw ValidationException::withMessages([
                'name' => "Your package allows $limit active agents. Ask Softnite to upgrade.",
            ]);
        }
    }
}
