<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\DndNumber;
use App\Models\Lead;
use App\Models\LeadImport;
use App\Models\User;
use App\Services\Leads\LeadAssigner;
use App\Services\Leads\LeadImporter;
use App\Support\Languages;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Leads for Admin / sub-admin: upload Excel, add one, give to agents automatically, transfer, see history.
 * Even here the number is masked; "Show number" reveals it and writes an audit line.
 */
class LeadController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->only(['search', 'campaign_id', 'status', 'agent_id', 'source', 'flag']);

        $leads = Lead::with(['campaign:id,name', 'agent:id,name'])
            ->when($filters['search'] ?? null, function ($q, $s) {
                $digits = preg_replace('/\D/', '', $s);
                $q->where(
                    fn ($w) => $w
                        ->where('name', 'like', "%$s%")
                        ->when(strlen($digits) >= 4, fn ($x) => $x->orWhere('phone', 'like', "%$digits%")),
                );
            })
            ->when($filters['campaign_id'] ?? null, fn ($q, $v) => $q->where('campaign_id', $v))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when(
                $filters['agent_id'] ?? null,
                fn ($q, $v) => $v === 'none' ? $q->whereNull('assigned_to') : $q->where('assigned_to', $v),
            )
            ->when($filters['source'] ?? null, fn ($q, $v) => $q->where('source', $v))
            ->when(($filters['flag'] ?? null) === 'dnd', fn ($q) => $q->where('is_dnd', true))
            ->when(($filters['flag'] ?? null) === 'invalid', fn ($q) => $q->where('is_invalid', true))
            ->latest('id')
            ->paginate(50)
            ->withQueryString()
            ->through(
                fn (Lead $l) => [
                    'id' => $l->id,
                    'name' => $l->name,
                    'phone' => $l->maskedPhone(),
                    'state' => $l->state,
                    'language' => $l->language,
                    'source' => $l->source,
                    'status' => $l->status,
                    'campaign' => $l->campaign?->name,
                    'agent' => $l->agent?->name,
                    'is_dnd' => $l->is_dnd,
                    'is_invalid' => $l->is_invalid,
                    'reschedule_at' => $l->reschedule_at?->toIso8601String(),
                    'attempts' => $l->attempts,
                    'created_at' => $l->created_at?->toIso8601String(),
                ],
            );

        return Inertia::render('admin/Leads', [
            'leads' => $leads,
            'filters' => $filters,
            'campaigns' => Campaign::orderBy('name')->get(['id', 'name']),
            'agents' => User::where('role', User::AGENT)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'languages']),
            'languages' => Languages::options(),
            'imports' => LeadImport::with('campaign:id,name')->latest()->limit(5)->get(),
            'unassigned' => Lead::workable()->whereNull('assigned_to')->count(),
        ]);
    }

    public function store(Request $request, LeadAssigner $assigner): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email'],
            'state' => ['nullable', 'string', 'max:60'],
            'city' => ['nullable', 'string', 'max:80'],
            'language' => ['nullable', Rule::in(Languages::codes())],
            'campaign_id' => ['nullable', 'exists:campaigns,id'],
        ]);
        $phone = Phone::clean($data['phone']);
        $lead = Lead::create([
            ...$data,
            'phone' => $phone,
            'language' => $data['language'] ?? Languages::forState($data['state'] ?? null),
            'source' => 'manual',
            'is_invalid' => ! Phone::isValid($phone),
            'is_dnd' => DndNumber::where('phone', $phone)->exists(),
            'created_by' => $request->user()->id,
        ]);
        $assigner->assign(collect([$lead]));

        return back()->with(
            'success',
            'Lead added'.($lead->assigned_to ? ' and given to '.$lead->fresh()->agent?->name : '.'),
        );
    }

    public function upload(Request $request, LeadImporter $importer, LeadAssigner $assigner): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
            'campaign_id' => ['nullable', 'exists:campaigns,id'],
            'assign_now' => ['boolean'],
        ]);

        $result = $importer->import($request->file('file'), $request->integer('campaign_id') ?: null);
        $assigned = 0;
        if ($request->boolean('assign_now', true)) {
            $assigned = $assigner->assign(
                Lead::where('source_ref', $result->file_name)
                    ->whereNull('assigned_to')
                    ->where('created_at', '>=', $result->created_at)
                    ->get(),
            );
        }

        return back()->with(
            'success',
            "{$result->added} leads added, {$result->duplicates} duplicates skipped, ".
                "{$result->dnd} DND, {$result->invalid} invalid. $assigned given to agents.",
        );
    }

    /** A sample Excel (CSV) with the right column names. */
    public function template(): StreamedResponse
    {
        return response()->streamDownload(
            function () {
                echo "name,mobile,email,state,city,language\n";
                echo "Ravi Kumar,9876543210,ravi@example.com,Rajasthan,Jaipur,Hindi\n";
                echo "Priya,9123456780,,Tamil Nadu,Chennai,\n";
            },
            'leads-template.csv',
            ['Content-Type' => 'text/csv'],
        );
    }

    /** Give all unassigned (or the selected) leads to agents by language and load. */
    public function assign(Request $request, LeadAssigner $assigner): RedirectResponse
    {
        $ids = $request->input('ids', []);
        $leads = Lead::workable()
            ->whereNull('assigned_to')
            ->with('campaign')
            ->when($ids, fn ($q) => $q->whereIn('id', $ids))
            ->get();
        $count = $assigner->assign($leads);

        return back()->with(
            'success',
            "$count leads given to agents.".
                ($count < $leads->count() ? ' Some could not be given: add agents who speak their language.' : ''),
        );
    }

    public function transfer(Request $request, LeadAssigner $assigner): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'agent_id' => ['required', Rule::exists('users', 'id')->where('role', User::AGENT)],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $count = $assigner->transfer(
            Lead::with('agent')->whereIn('id', $data['ids'])->get(),
            User::findOrFail($data['agent_id']),
            $data['note'] ?? null,
        );

        return back()->with('success', "$count leads transferred.");
    }

    public function show(Lead $lead): Response
    {
        $lead->load(['campaign:id,name', 'agent:id,name', 'activities.user:id,name', 'calls.agent:id,name', 'calls.quality']);

        return Inertia::render('admin/LeadShow', [
            'lead' => [
                ...$lead->toAgentArray(),
                'agent' => $lead->agent?->name,
                'is_dnd' => $lead->is_dnd,
                'is_invalid' => $lead->is_invalid,
            ],
            'activities' => $lead->activities->map(
                fn ($a) => [
                    'type' => $a->type,
                    'outcome' => $a->outcome,
                    'note' => $a->note,
                    'user' => $a->user?->name,
                    'at' => $a->created_at?->toIso8601String(),
                ],
            ),
            'calls' => $lead->calls->map->toListArray(),
            'agents' => User::where('role', User::AGENT)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    /** Admin wants the full number: allowed, but every time is written in the audit log. */
    public function reveal(Request $request, Lead $lead): JsonResponse
    {
        AuditLog::record('viewed_full_number', $lead, $lead->maskedPhone());

        return response()->json(['phone' => $lead->phone, 'email' => $lead->email]);
    }
}
