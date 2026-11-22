<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\CampaignScript;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Agent app → Campaigns: the agent's campaigns with script and Q&A, to read or download. */
class CampaignController extends Controller
{
    public function index(Request $request): Response
    {
        $campaigns = $this->mine($request->user())->with('scripts')->orderBy('name')->get();
        $chosen = $campaigns->firstWhere('id', $request->integer('campaign')) ?? $campaigns->first();

        return Inertia::render('agent/Campaigns', [
            'campaigns' => $campaigns->map->only('id', 'name'),
            'chosen' => $chosen?->only('id', 'name', 'description'),
            'scripts' => $chosen?->scripts->map(
                fn (CampaignScript $s) => ['language' => $s->language, 'text' => $s->script, 'qa' => $s->qa ?? []],
            ) ?? [],
            'language' => $chosen?->scriptFor($request->user()->locale)?->language,
        ]);
    }

    /** Script and Q&A as a text file. */
    public function download(Request $request, Campaign $campaign, string $language): StreamedResponse
    {
        abort_unless($this->mine($request->user())->whereKey($campaign->id)->exists(), 404);
        $script = $campaign->scripts()->where('language', $language)->firstOrFail();

        return response()->streamDownload(
            function () use ($campaign, $script) {
                echo "\u{FEFF}{$campaign->name}\r\n\r\n{$script->script}\r\n";
                foreach ($script->qa ?? [] as $pair) {
                    echo "\r\nQ: {$pair['q']}\r\nA: {$pair['a']}\r\n";
                }
            },
            "{$campaign->name}-$language.txt",
            ['Content-Type' => 'text/plain; charset=UTF-8'],
        );
    }

    /** Active campaigns of my department, my partner, or with leads given to me. */
    private function mine(User $me): Builder
    {
        return Campaign::where('status', 'active')->where(
            fn ($q) => $q
                ->whereIn('group_id', $me->groups()->pluck('groups.id'))
                ->when($me->partner_id, fn ($w, $partnerId) => $w->orWhere('partner_id', $partnerId))
                ->orWhereHas('leads', fn ($lead) => $lead->where('assigned_to', $me->id)),
        );
    }
}
