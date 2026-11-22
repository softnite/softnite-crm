<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Group;
use App\Models\Lead;
use App\Models\Partner;
use App\Support\Languages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Campaigns, and their script + questions & answers in each language. */
class CampaignController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Campaigns', [
            'campaigns' => Campaign::with('group:id,name', 'partner:id,name', 'scripts:id,campaign_id,language')
                ->withCount([
                    'leads',
                    'leads as open_leads_count' => fn ($q) => $q->workable(),
                    'leads as qualified_count' => fn ($q) => $q->where('status', 'qualified'),
                ])
                ->latest()
                ->get(),
            'groups' => Group::orderBy('name')->get(['id', 'name']),
            'partners' => Partner::where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $campaign = Campaign::create($this->validated($request) + ['created_by' => $request->user()->id]);

        return redirect("/admin/campaigns/{$campaign->id}")->with('success', 'Campaign created. Now add the script.');
    }

    public function show(Campaign $campaign): Response
    {
        $campaign->load('group:id,name', 'scripts');

        return Inertia::render('admin/CampaignShow', [
            'campaign' => $campaign,
            'groups' => Group::orderBy('name')->get(['id', 'name']),
            'partners' => Partner::where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
            'languages' => Languages::options(),
            'outcomes' => Lead::where('campaign_id', $campaign->id)
                ->selectRaw('status, count(*) as n')
                ->groupBy('status')
                ->pluck('n', 'status'),
        ]);
    }

    public function update(Request $request, Campaign $campaign): RedirectResponse
    {
        $campaign->update($this->validated($request));

        return back()->with('success', 'Saved.');
    }

    public function saveScript(Request $request, Campaign $campaign, string $language): RedirectResponse
    {
        abort_unless(Languages::isValid($language), 404);
        $data = $request->validate([
            'script' => ['required', 'string', 'max:20000'],
            'qa' => ['array', 'max:50'],
            'qa.*.q' => ['required', 'string', 'max:500'],
            'qa.*.a' => ['required', 'string', 'max:2000'],
        ]);
        $campaign->scripts()->updateOrCreate(['language' => $language], $data + ['qa' => []]);

        return back()->with('success', 'Script saved.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'group_id' => ['nullable', 'exists:groups,id'],
            'partner_id' => ['nullable', 'exists:partners,id'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::in(['active', 'paused', 'closed'])],
        ]);
    }
}
