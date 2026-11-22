<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ArrayExport;
use App\Http\Controllers\Controller;
use App\Models\Central\LoginDirectory;
use App\Models\Document;
use App\Models\Partner;
use App\Models\PartnerService;
use App\Models\User;
use App\Services\Numbers\NumberShare;
use App\Support\TrustedDevices;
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
 * Admin → Partners: the client companies. Details, assigned agents (an agent works for one partner), services, numbers,
 * portal logins (add, switch off, new password), documents, Excel.
 */
class PartnerController extends Controller
{
    public function index(NumberShare $numbers): Response
    {
        return Inertia::render('admin/Partners', [
            'partners' => Partner::withCount(['campaigns', 'tickets' => fn ($q) => $q->where('status', 'open')])
                ->with(
                    'logins:id,partner_id,name,email,is_active',
                    'agents:id,partner_id,name,agent_code,languages',
                    'services.agentService',
                    'numbers:id,partner_id,number',
                )
                ->orderBy('name')
                ->get()
                ->map(
                    fn (Partner $p) => [
                        ...$p->only(
                            'id',
                            'code',
                            'name',
                            'contact_person',
                            'mobile',
                            'email',
                            'gstin',
                            'pan',
                            'address',
                            'pincode',
                            'state',
                            'is_active',
                            'campaigns_count',
                            'tickets_count',
                        ),
                        'logins' => $p->logins,
                        'agents' => $p->agents,
                        'services' => $p->services->map->toOption(),
                        'numbers' => $p->numbers->pluck('number'),
                        'agent_ids' => $p->agents->pluck('id'),
                        'service_ids' => $p->services->pluck('id'),
                        'number_ids' => $p->numbers->pluck('id'),
                        'documents' => Document::where('owner_type', 'partner')
                            ->where('owner_id', $p->id)
                            ->latest()
                            ->get(['id', 'type', 'title', 'period']),
                    ],
                ),
            'agents' => User::where('role', User::AGENT)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'agent_code', 'languages', 'partner_id']),
            'services' => PartnerService::with('agentService')->get()->map->toOption(),
            'numbers' => $numbers->options(),
            'states' => array_values(config('crm.gst_states')),
            'documentTypes' => Document::TYPES,
        ]);
    }

    public function store(Request $request, NumberShare $numbers): RedirectResponse
    {
        $data = $this->validated($request);
        DB::connection('tenant')->transaction(fn () => $this->saveLinks(Partner::create($data), $data, $numbers));

        return back()->with('success', __('Partner added.'));
    }

    public function update(Request $request, Partner $partner, NumberShare $numbers): RedirectResponse
    {
        $data = $this->validated($request, $partner);
        DB::connection('tenant')->transaction(function () use ($partner, $data, $numbers) {
            $partner->update($data);
            $this->saveLinks($partner, $data, $numbers);
        });

        return back()->with('success', __('Saved.'));
    }

    /** Give a person of the partner company a login to the partner portal. */
    public function addLogin(Request $request, Partner $partner): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users')],
            'password' => ['required', 'string', 'min:8'],
        ]);
        if (LoginDirectory::tenantFor($data['email'])) {
            throw ValidationException::withMessages(['email' => __('This login is already used. Choose another one.')]);
        }
        User::create(
            $data + ['role' => User::PARTNER, 'partner_id' => $partner->id, 'takes_incoming' => false, 'takes_outgoing' => false],
        );

        return back()->with('success', __('Login created.'));
    }

    /** Switch a portal login on / off, or give it a new password. */
    public function updateLogin(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === User::PARTNER, 404);
        $data = $request->validate(['is_active' => ['sometimes', 'boolean'], 'password' => ['sometimes', 'string', 'min:8']]);
        $user->update($data);
        TrustedDevices::forgetUser($user->scope(), $user->id);

        return back()->with('success', isset($data['password']) ? __('New password saved.') : __('Saved.'));
    }

    public function export(): BinaryFileResponse
    {
        $rows = Partner::with('agents', 'services.agentService', 'numbers')
            ->orderBy('name')
            ->get()
            ->map(
                fn (Partner $p) => [
                    $p->code,
                    $p->name,
                    $p->contact_person,
                    $p->mobile,
                    $p->email,
                    $p->address,
                    $p->pincode,
                    $p->state,
                    $p->gstin,
                    $p->pan,
                    $p->agents->map(fn ($a) => "{$a->name} ({$a->agent_code})")->implode(', '),
                    $p->services->map(fn ($s) => "{$s->agentService->name} {$s->agentService->grade} ₹{$s->price}")->implode(', '),
                    $p->numbers->pluck('number')->implode(', '),
                    $p->is_active ? 'Active' : 'Off',
                ],
            )
            ->all();

        return Excel::download(
            new ArrayExport(
                [
                    'Partner ID',
                    'Name',
                    'Contact person',
                    'Mobile',
                    'Email',
                    'Address',
                    'PIN code',
                    'State',
                    'GSTIN',
                    'PAN',
                    'Agents',
                    'Services',
                    'Virtual numbers',
                    'Status',
                ],
                $rows,
            ),
            'partners.xlsx',
        );
    }

    private function saveLinks(Partner $partner, array $data, NumberShare $numbers): void
    {
        User::where('role', User::AGENT)
            ->where('partner_id', $partner->id)
            ->whereNotIn('id', $data['agent_ids'])
            ->update(['partner_id' => null]);
        User::where('role', User::AGENT)
            ->whereIn('id', $data['agent_ids'])
            ->update(['partner_id' => $partner->id]);
        $partner->services()->sync($data['service_ids']);
        $numbers->giveToPartner($partner, $data['number_ids']);
    }

    private function validated(Request $request, ?Partner $partner = null): array
    {
        return $request->validate(
            [
                'code' => ['required', 'alpha_dash:ascii', 'max:30', Rule::unique('partners')->ignore($partner)],
                'name' => ['required', 'string', 'max:150'],
                'contact_person' => ['nullable', 'string', 'max:120'],
                'mobile' => ['nullable', 'digits:10'],
                'email' => ['nullable', 'email', 'max:150'],
                'gstin' => ['nullable', 'string', 'size:15'],
                'pan' => ['nullable', 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/i'],
                'address' => ['nullable', 'string', 'max:500'],
                'pincode' => ['nullable', 'digits:6'],
                'state' => ['nullable', 'string', 'max:60'],
                'is_active' => ['boolean'],
                'agent_ids' => ['present', 'array'],
                // Only agents who work for nobody, or already for this partner
                'agent_ids.*' => [
                    Rule::in(
                        User::where('role', User::AGENT)
                            ->where(
                                fn ($q) => $q
                                    ->whereNull('partner_id')
                                    ->when($partner, fn ($w) => $w->orWhere('partner_id', $partner->id)),
                            )
                            ->pluck('id'),
                    ),
                ],
                'service_ids' => ['present', 'array'],
                'service_ids.*' => ['exists:partner_services,id'],
                'number_ids' => ['present', 'array'],
                'number_ids.*' => ['exists:virtual_numbers,id'],
            ],
            ['agent_ids.*.in' => __('One of the agents works for another partner.')],
        );
    }
}
