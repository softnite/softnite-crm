<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\CallLog;
use App\Models\Lead;
use App\Services\Billing\CallBilling;
use App\Telephony\OperatorRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** One lead on the agent's phone: script in the agent's language, Call Now, and the outcome form. */
class LeadController extends Controller
{
    public function show(Request $request, Lead $lead, OperatorRegistry $operators): Response
    {
        $this->authorizeLead($request, $lead);
        $lead->load('campaign.scripts', 'activities.user:id,name');

        $script = $lead->campaign?->scriptFor($request->user()->locale) ?? $lead->campaign?->scriptFor($lead->language ?? 'hi');

        return Inertia::render('agent/Lead', [
            'lead' => $lead->toAgentArray(),
            'script' => $script ? ['language' => $script->language, 'text' => $script->script, 'qa' => $script->qa ?? []] : null,
            'otherScripts' => $lead->campaign?->scripts->pluck('language') ?? [],
            'history' => $lead->activities->take(20)->map(
                fn ($a) => [
                    'type' => $a->type,
                    'outcome' => $a->outcome,
                    'note' => $a->note,
                    'user' => $a->user?->name,
                    'at' => $a->created_at?->toIso8601String(),
                ],
            ),
            'outcomes' => config('crm.outcomes'),
            'canCall' => $operators->current()->canDialOut(),
        ]);
    }

    /**
     * Save what happened on the call. Reschedule needs a date & time (a reminder comes back then);
     * "Not connected / Not answered" stay open for another try.
     */
    public function outcome(Request $request, Lead $lead): RedirectResponse
    {
        $this->authorizeLead($request, $lead);
        $data = $request->validate([
            'outcome' => ['required', Rule::in(array_keys(config('crm.outcomes')))],
            'note' => ['nullable', 'string', 'max:2000'],
            'reschedule_at' => ['nullable', 'required_if:outcome,reschedule', 'date', 'after:now'],
        ]);

        $wasMissedCall = $lead->status === Lead::STATUS_MISSED_CALL;
        $lead->update([
            'status' => $data['outcome'],
            'reschedule_at' => $data['outcome'] === 'reschedule' ? $data['reschedule_at'] : null,
            'attempts' => $lead->attempts + 1,
            'last_called_at' => now(),
        ]);
        $lead->log('outcome', $data['outcome'], $data['note'] ?? null);

        if ($wasMissedCall) {
            CallLog::where('lead_id', $lead->id)
                ->where('is_missed', true)
                ->whereNull('called_back_at')
                ->update(['called_back_at' => now()]);
        }

        return redirect('/agent')->with('success', __('Saved'));
    }

    /** Call Now: works only when the operator gives the click-to-call API (see app/Telephony/README.md). */
    public function call(Request $request, Lead $lead, OperatorRegistry $operators): RedirectResponse
    {
        $this->authorizeLead($request, $lead);
        $operator = $operators->current();
        if (! $operator->canDialOut() || $lead->is_dnd || $lead->is_invalid) {
            return back()->with('error', __('Calling from the app is not switched on yet.'));
        }

        if (! CallBilling::canDialOut()) {
            return back()->with('error', __('The wallet balance is used up. Please ask your Admin to recharge.'));
        }
        // One of the agent's own outgoing numbers; the customer sees this number.
        $number = $request->user()->numbers()->usable()->where('direction', 'out')->inRandomOrder()->value('number');
        if (! $number) {
            return back()->with('error', __('No outgoing number is given to you. Please tell your Admin.'));
        }
        try {
            $operator->dialOut((string) $request->user()->phone_1, $lead->phone, $number);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', __('The call could not be started. Please tell your Admin.'));
        }
        $lead->log('call', note: 'Call Now pressed');

        return back()->with('success', __('Your phone will ring now.'));
    }

    /** Agents can only open their own leads. */
    private function authorizeLead(Request $request, Lead $lead): void
    {
        abort_unless($lead->assigned_to === $request->user()->id, 403);
    }
}
