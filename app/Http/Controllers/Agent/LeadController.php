<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\CallLog;
use App\Models\Lead;
use App\Services\Billing\CallBilling;
use App\Services\Reports\LeadResults;
use App\Telephony\OperatorRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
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
            'outcomes' => self::outcomesFor($lead),
            'states' => array_values(array_unique(config('crm.gst_states'))),
            'canCall' => $operators->current()->canDialOut(),
        ]);
    }

    /**
     * Save what happened on the call. Qualified needs the customer's state and product; reschedule needs a date & time
     * (a reminder comes back then); "Not connected / Not answered" stay open for another try.
     */
    public function outcome(Request $request, Lead $lead): RedirectResponse
    {
        $this->authorizeLead($request, $lead);
        $data = $request->validate([
            'outcome' => ['required', Rule::in(array_keys(self::outcomesFor($lead)))],
            'note' => ['nullable', 'required_if:outcome,reschedule,not_interested,feedback', 'string', 'max:2000'],
            'name' => ['nullable', 'required_if:outcome,qualified', 'string', 'max:120'],
            'phone_2' => ['nullable', 'digits:10'],
            'address' => ['nullable', 'string', 'max:500'],
            'state' => ['nullable', 'required_if:outcome,qualified', Rule::in(config('crm.gst_states'))],
            'product' => ['nullable', 'required_if:outcome,qualified', 'string', 'max:500'],
            'reschedule_at' => ['nullable', 'required_if:outcome,reschedule', 'date', 'after:now'],
        ]);

        $wasMissedCall = $lead->status === Lead::STATUS_MISSED_CALL;
        $lead->update([
            'status' => $data['outcome'],
            'reschedule_at' => $data['outcome'] === 'reschedule' ? $data['reschedule_at'] : null,
            'attempts' => $lead->attempts + 1,
            'last_called_at' => now(),
            ...$data['outcome'] === 'qualified'
                ? array_filter(Arr::only($data, ['name', 'phone_2', 'address', 'state', 'product']))
                : [],
        ]);
        $lead->log('outcome', $data['outcome'], $data['note'] ?? null);

        if ($wasMissedCall) {
            CallLog::where('lead_id', $lead->id)
                ->where('is_missed', true)
                ->whereNull('called_back_at')
                ->update(['called_back_at' => now()]);
        }

        return redirect($lead->source === 'incoming' ? '/agent/incoming' : '/agent')->with('success', __('Saved'));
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

    /** Callers have no "not answered". @return array<string, string> */
    private static function outcomesFor(Lead $lead): array
    {
        return Arr::only(config('crm.outcomes'), LeadResults::STATUSES[$lead->source === 'incoming' ? 'in' : 'out']);
    }

    /** Agents can only open their own leads. */
    private function authorizeLead(Request $request, Lead $lead): void
    {
        abort_unless($lead->assigned_to === $request->user()->id, 403);
    }
}
