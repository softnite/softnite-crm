<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ArrayExport;
use App\Http\Controllers\Controller;
use App\Models\AgentService;
use App\Models\PartnerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Admin → Services: agent services (name, grade, price) and partner services (an agent service at its own price).
 * A service that an agent or partner has cannot be changed or deleted.
 */
class ServiceController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Services', [
            'agentServices' => AgentService::with('agents:id,name,agent_code,agent_service_id')
                ->withCount('partnerServices')
                ->orderBy('name')
                ->orderBy('grade')
                ->get()
                ->map(
                    fn (AgentService $s) => [
                        'id' => $s->id,
                        'name' => $s->name,
                        'grade' => $s->grade,
                        'price' => (float) $s->price,
                        'used_by' => $s->agents->map(fn ($agent) => "{$agent->name} ({$agent->agent_code})"),
                        'locked' => $s->agents->isNotEmpty() || $s->partner_services_count > 0,
                    ],
                ),
            'partnerServices' => PartnerService::with('agentService', 'partners:id,name,code')
                ->get()
                ->map(
                    fn (PartnerService $s) => $s->toOption() + [
                        'agent_service_id' => $s->agent_service_id,
                        'used_by' => $s->partners->map(fn ($partner) => "{$partner->name} ({$partner->code})"),
                        'locked' => $s->partners->isNotEmpty(),
                    ],
                )
                ->sortBy('name')
                ->values(),
        ]);
    }

    public function storeAgentService(Request $request): RedirectResponse
    {
        AgentService::create($this->agentServiceData($request));

        return back()->with('success', __('Service added.'));
    }

    public function updateAgentService(Request $request, AgentService $service): RedirectResponse
    {
        if ($this->isUsed($service)) {
            return back()->with('error', __('This service is in use, so it cannot be changed or deleted.'));
        }
        $service->update($this->agentServiceData($request, $service));

        return back()->with('success', __('Saved.'));
    }

    public function destroyAgentService(AgentService $service): RedirectResponse
    {
        if ($this->isUsed($service)) {
            return back()->with('error', __('This service is in use, so it cannot be changed or deleted.'));
        }
        $service->delete();

        return back()->with('success', __('Service deleted.'));
    }

    public function storePartnerService(Request $request): RedirectResponse
    {
        PartnerService::create(
            $request->validate(
                [
                    'agent_service_id' => ['required', 'exists:agent_services,id', 'unique:partner_services'],
                    'price' => ['required', 'numeric', 'min:0', 'max:10000000'],
                ],
                ['agent_service_id.unique' => __('This service is already in the list.')],
            ),
        );

        return back()->with('success', __('Service added.'));
    }

    public function updatePartnerService(Request $request, PartnerService $service): RedirectResponse
    {
        if ($service->partners()->exists()) {
            return back()->with('error', __('This service is in use, so it cannot be changed or deleted.'));
        }
        $service->update($request->validate(['price' => ['required', 'numeric', 'min:0', 'max:10000000']]));

        return back()->with('success', __('Saved.'));
    }

    public function destroyPartnerService(PartnerService $service): RedirectResponse
    {
        if ($service->partners()->exists()) {
            return back()->with('error', __('This service is in use, so it cannot be changed or deleted.'));
        }
        $service->delete();

        return back()->with('success', __('Service deleted.'));
    }

    /** kind = agent | partner: one row per agent / partner that has the service. */
    public function export(string $kind): BinaryFileResponse
    {
        $rows =
            $kind === 'agent'
                ? AgentService::with('agents')
                    ->get()
                    ->flatMap(
                        fn (AgentService $s) => $this->exportRows(
                            [$s->name, $s->grade, (float) $s->price],
                            $s->agents->map(fn ($a) => [$a->name, $a->agent_code])->all(),
                        ),
                    )
                : PartnerService::with('agentService', 'partners')
                    ->get()
                    ->flatMap(
                        fn (PartnerService $s) => $this->exportRows(
                            [$s->agentService->name, $s->agentService->grade, (float) $s->price],
                            $s->partners->map(fn ($p) => [$p->name, $p->code])->all(),
                        ),
                    );
        $who = $kind === 'agent' ? 'Agent' : 'Partner';

        return Excel::download(
            new ArrayExport(['Service', 'Grade', 'Price', "$who name", "$who ID"], $rows->all()),
            "$kind-services.xlsx",
        );
    }

    /** @return list<array> */
    private function exportRows(array $service, array $people): array
    {
        return array_map(fn (array $person) => [...$service, ...$person], $people ?: [['', '']]);
    }

    private function isUsed(AgentService $service): bool
    {
        return $service->agents()->exists() || $service->partnerServices()->exists();
    }

    private function agentServiceData(Request $request, ?AgentService $service = null): array
    {
        return $request->validate(
            [
                'name' => ['required', 'string', 'max:100'],
                'grade' => [
                    'required',
                    'string',
                    'max:30',
                    Rule::unique('agent_services')->where('name', $request->input('name'))->ignore($service),
                ],
                'price' => ['required', 'numeric', 'min:0', 'max:10000000'],
            ],
            ['grade.unique' => __('This service with this grade is already in the list.')],
        );
    }
}
