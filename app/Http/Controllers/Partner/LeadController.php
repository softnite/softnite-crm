<?php

namespace App\Http\Controllers\Partner;

use App\Exports\ArrayExport;
use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Lead;
use App\Models\User;
use App\Services\Leads\LeadAssigner;
use App\Services\Leads\LeadUpload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Partner portal → Leads: upload an Excel into a campaign, see the result (qualified, DND, invalid), and transfer leads
 * to another of the partner's agents. Customer numbers are masked.
 */
class LeadController extends Controller
{
    public function index(Request $request): Response
    {
        $partner = $request->user()->partner;
        $search = trim((string) $request->input('search'));

        return Inertia::render('partner/Leads', [
            'leads' => Lead::forPartner($partner)
                ->with('campaign:id,name', 'agent:id,name')
                ->when($search !== '', fn ($q) => $q->where('name', 'like', "%$search%"))
                ->when($request->input('campaign_id'), fn ($q, $id) => $q->where('campaign_id', $id))
                ->when($request->input('agent_id'), fn ($q, $id) => $q->where('assigned_to', $id))
                ->when(
                    $request->input('flag'),
                    fn ($q, $flag) => match ($flag) {
                        'dnd' => $q->where('is_dnd', true),
                        'invalid' => $q->where('is_invalid', true),
                        default => $q->where('is_dnd', false)->where('is_invalid', false),
                    },
                )
                ->latest('id')
                ->paginate(50)
                ->withQueryString()
                ->through(
                    fn (Lead $lead) => [
                        'id' => $lead->id,
                        'name' => $lead->name,
                        'phone' => $lead->maskedPhone(),
                        'state' => $lead->state,
                        'campaign' => $lead->campaign?->name,
                        'agent' => $lead->agent?->name,
                        'status' => $lead->status,
                        'is_dnd' => $lead->is_dnd,
                        'is_invalid' => $lead->is_invalid,
                    ],
                ),
            'campaigns' => Campaign::where('partner_id', $partner->id)
                ->orderBy('name')
                ->get(['id', 'name']),
            'agents' => $partner
                ->agents()
                ->orderBy('name')
                ->get(['users.id', 'users.name', 'users.agent_code']),
            'filters' => $request->only('search', 'campaign_id', 'agent_id', 'flag'),
        ]);
    }

    /** An agent ID in the file gives the lead to that agent; the others are shared out among the partner's agents. */
    public function upload(Request $request, LeadUpload $upload): RedirectResponse
    {
        $partner = $request->user()->partner;
        $data = $request->validate([
            'campaign_id' => ['required', Rule::exists('campaigns', 'id')->where('partner_id', $partner->id)],
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
        ]);
        $agents = $partner->agents()->pluck('users.id', 'users.agent_code');
        $result = $upload->run($request->file('file'), (int) $data['campaign_id'], agentsByCode: $agents->all());

        return back()->with(
            'success',
            __(':added leads added, :duplicates duplicates skipped, :dnd DND, :invalid invalid.', [
                'added' => $result->added,
                'duplicates' => $result->duplicates,
                'dnd' => $result->dnd,
                'invalid' => $result->invalid,
            ]),
        );
    }

    /** The empty Excel file to fill in. */
    public function template(): BinaryFileResponse
    {
        return Excel::download(
            new ArrayExport(
                ['name', 'mobile', 'email', 'state', 'language', 'agent_id'],
                [['Ravi Kumar', '9876543210', 'ravi@example.com', 'Karnataka', 'Kannada', '']],
            ),
            'leads-template.xlsx',
        );
    }

    public function transfer(Request $request, LeadAssigner $assigner): RedirectResponse
    {
        $partner = $request->user()->partner;
        $data = $request->validate([
            'lead_ids' => ['required', 'array', 'max:500'],
            'lead_ids.*' => ['integer'],
            'agent_id' => ['required', Rule::in($partner->agents()->where('is_active', true)->pluck('users.id'))],
        ]);
        $leads = Lead::forPartner($partner)->whereIn('id', $data['lead_ids'])->with('agent')->get();
        $assigner->transfer($leads, User::whereKey($data['agent_id'])->firstOrFail());

        return back()->with('success', __(':count leads transferred.', ['count' => $leads->count()]));
    }
}
