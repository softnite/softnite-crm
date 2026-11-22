<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Group;
use App\Models\Lead;
use App\Support\Languages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Partner portal → Campaigns: make and edit own campaigns, with the script and Q&A in each language. */
class CampaignController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('partner/Campaigns', [
            'campaigns' => Campaign::where('partner_id', $request->user()->partner_id)
                ->with('group:id,name', 'scripts:id,campaign_id,language')
                ->withCount(['leads', 'leads as qualified_count' => fn ($q) => $q->where('status', 'qualified')])
                ->latest('id')
                ->get(),
            'groups' => Group::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $campaign = Campaign::create([
            ...$this->validated($request),
            'partner_id' => $request->user()->partner_id,
            'created_by' => $request->user()->id,
        ]);

        return redirect("/partner/campaigns/{$campaign->id}")->with('success', __('Campaign made. Now add the script.'));
    }

    public function show(Request $request, Campaign $campaign): Response
    {
        $this->authorizeCampaign($request, $campaign);
        $campaign->load('group:id,name', 'scripts');

        return Inertia::render('admin/CampaignShow', [
            'base' => '/partner/campaigns',
            'campaign' => $campaign,
            'groups' => Group::orderBy('name')->get(['id', 'name']),
            'partners' => [],
            'languages' => Languages::options(),
            'outcomes' => Lead::where('campaign_id', $campaign->id)
                ->selectRaw('status, count(*) as n')
                ->groupBy('status')
                ->pluck('n', 'status'),
        ]);
    }

    public function update(Request $request, Campaign $campaign): RedirectResponse
    {
        $this->authorizeCampaign($request, $campaign);
        $campaign->update($this->validated($request));

        return back()->with('success', __('Saved.'));
    }

    public function saveScript(Request $request, Campaign $campaign, string $language): RedirectResponse
    {
        $this->authorizeCampaign($request, $campaign);
        abort_unless(Languages::isValid($language), 404);
        $data = $request->validate([
            'script' => ['required', 'string', 'max:20000'],
            'qa' => ['array', 'max:50'],
            'qa.*.q' => ['required', 'string', 'max:500'],
            'qa.*.a' => ['required', 'string', 'max:2000'],
        ]);
        $campaign->scripts()->updateOrCreate(['language' => $language], $data + ['qa' => []]);

        return back()->with('success', __('Script saved.'));
    }

    private function authorizeCampaign(Request $request, Campaign $campaign): void
    {
        abort_unless($campaign->partner_id === $request->user()->partner_id, 404);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'group_id' => ['required', 'exists:groups,id'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::in(['active', 'paused', 'closed'])],
        ]);
    }
}
