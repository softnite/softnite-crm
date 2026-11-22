<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Models\CallLog;
use App\Models\Campaign;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Ticket;
use App\Services\Leads\LeadAssigner;
use App\Services\Leads\LeadImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Partner portal — a client company sees only its own campaigns:
 *   dashboard (results per campaign), upload leads into its campaign, calls with recordings and quality,
 *   invoices and documents. Customer numbers are masked here too.
 */
class PortalController extends Controller
{
    public function dashboard(Request $request): Response
    {
        $partnerId = $request->user()->partner_id;

        return Inertia::render('partner/Dashboard', [
            'campaigns' => Campaign::where('partner_id', $partnerId)
                ->withCount([
                    'leads',
                    'leads as open_count' => fn ($q) => $q->workable(),
                    'leads as qualified_count' => fn ($q) => $q->where('status', 'qualified'),
                    'leads as not_interested_count' => fn ($q) => $q->where('status', 'not_interested'),
                ])
                ->latest()
                ->get(),
            'openTickets' => Ticket::where('partner_id', $partnerId)->where('status', 'open')->count(),
            'unpaid' => (float) Invoice::where('partner_id', $partnerId)->where('status', 'unpaid')->sum('total'),
        ]);
    }

    public function upload(Request $request, Campaign $campaign, LeadImporter $importer, LeadAssigner $assigner): RedirectResponse
    {
        abort_unless($campaign->partner_id === $request->user()->partner_id, 403);
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240']]);

        $result = $importer->import($request->file('file'), $campaign->id);
        $assigner->assign(Lead::where('campaign_id', $campaign->id)->whereNull('assigned_to')->with('campaign')->get());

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

    public function calls(Request $request): Response
    {
        $partnerId = $request->user()->partner_id;
        $calls = CallLog::with(['lead:id,name,campaign_id', 'agent:id,name', 'quality'])
            ->whereHas('lead.campaign', fn ($q) => $q->where('partner_id', $partnerId))
            ->latest('started_at')
            ->paginate(50)
            ->through(fn (CallLog $c) => [...$c->toListArray(), 'marks' => $c->quality?->marks]);

        return Inertia::render('partner/Calls', ['calls' => $calls, 'qualityPoints' => config('crm.quality_points')]);
    }

    /** A partner can listen only to calls of its own campaigns. */
    public function recording(Request $request, CallLog $call): StreamedResponse
    {
        abort_unless(
            $call->safeRecordingUrl() && Lead::forPartner($request->user()->partner)->whereKey($call->lead_id)->exists(),
            403,
        );

        return response()->stream(
            function () use ($call) {
                $body = Http::withOptions(['stream' => true])
                    ->timeout(60)
                    ->get($call->safeRecordingUrl())
                    ->toPsrResponse()
                    ->getBody();
                while (! $body->eof()) {
                    echo $body->read(8192);
                    flush();
                }
            },
            200,
            ['Content-Type' => 'audio/wav'],
        );
    }

    public function billing(Request $request): Response
    {
        $partnerId = $request->user()->partner_id;

        return Inertia::render('partner/Billing', [
            'invoices' => Invoice::where('partner_id', $partnerId)->latest('date')->get(),
            'documents' => Document::where('owner_type', 'partner')
                ->where('owner_id', $partnerId)
                ->latest()
                ->get(['id', 'type', 'title', 'period', 'created_at']),
            'documentTypes' => Document::TYPES,
        ]);
    }
}
