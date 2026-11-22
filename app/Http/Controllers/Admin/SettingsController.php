<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\DndNumber;
use App\Models\Holiday;
use App\Models\Lead;
use App\Models\Setting;
use App\Support\Phone;
use App\Telephony\OperatorRegistry;
use App\Telephony\UrlDialer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Admin settings: operator + webhook URLs to give the operator, office hours, Facebook lead forms,
 * the DND list and holidays. Secrets (Facebook token) are stored encrypted and never sent back to the browser.
 */
class SettingsController extends Controller
{
    public function index(OperatorRegistry $operators): Response
    {
        $token = tenant('webhook_token');
        $base = rtrim(config('app.url'), '/');
        $operator = (string) Setting::get('operator', 'vi');

        return Inertia::render('admin/Settings', [
            'settings' => [
                'operator' => $operator,
                'work_start' => Setting::get('work_start', config('crm.work_day.start')),
                'work_end' => Setting::get('work_end', config('crm.work_day.end')),
                'lunch_minutes' => (int) Setting::get('lunch_minutes', config('crm.work_day.lunch_minutes')),
                'facebook_verify_token' => Setting::get('facebook_verify_token'),
                'facebook_campaign_id' => Setting::get('facebook_campaign_id'),
                'facebook_token_saved' => (bool) Setting::get('facebook_page_token'),
                'facebook_secret_saved' => (bool) Setting::get('facebook_app_secret'),
                'pt_amount' => (float) Setting::get('pt_amount', config('crm.payroll.pt_amount')),
                'pt_from' => (float) Setting::get('pt_from', config('crm.payroll.pt_from')),
                // Phase 2: lead sources and AI
                'indiamart_key_saved' => (bool) Setting::get('indiamart_crm_key'),
                'indiamart_campaign_id' => Setting::get('indiamart_campaign_id'),
                'justdial_campaign_id' => Setting::get('justdial_campaign_id'),
                'webhook_campaign_id' => Setting::get('webhook_campaign_id'),
                'google_campaign_id' => Setting::get('google_campaign_id'),
                'google_key_saved' => (bool) Setting::get('google_lead_key'),
                'click_to_call_saved' => (bool) Setting::get('click_to_call_url'),
                'call_control_saved' => (bool) Setting::get('call_control_url'),
                'call_control_method' => Setting::get('call_control_method', 'GET'),
                'click_to_call_method' => Setting::get('click_to_call_method', 'GET'),
                'ai_scoring_enabled' => (bool) Setting::get('ai_scoring_enabled'),
                'deepgram_key_saved' => (bool) Setting::get('deepgram_api_key'),
                'sarvam_key_saved' => (bool) Setting::get('sarvam_api_key'),
                'anthropic_key_saved' => (bool) Setting::get('anthropic_api_key'),
            ],
            'justdialWebhook' => "$base/hooks/justdial/$token",
            'leadsWebhook' => "$base/hooks/leads/$token",
            'googleWebhook' => "$base/hooks/google/$token",
            'operators' => $operators->keys(),
            'canDialOut' => $operators->current()->canDialOut(),
            'webhooks' => collect(['dial', 'attended', 'post', 'missed'])->mapWithKeys(
                fn ($e) => [$e => "$base/hooks/$operator/$token/$e"],
            ),
            'facebookWebhook' => "$base/hooks/facebook/$token",
            'campaigns' => Campaign::orderBy('name')->get(['id', 'name']),
            'dndCount' => DndNumber::count(),
            'holidays' => Holiday::orderBy('date')->whereYear('date', '>=', now()->year)->get(),
        ]);
    }

    public function update(Request $request, OperatorRegistry $operators): RedirectResponse
    {
        $data = $request->validate([
            'operator' => ['required', Rule::in($operators->keys())],
            'work_start' => ['required', 'date_format:H:i'],
            'work_end' => ['required', 'date_format:H:i', 'after:work_start'],
            'lunch_minutes' => ['required', 'integer', 'min:0', 'max:180'],
            'facebook_verify_token' => ['nullable', 'string', 'max:100'],
            'facebook_campaign_id' => ['nullable', 'exists:campaigns,id'],
            'facebook_page_token' => ['nullable', 'string', 'max:500'],
            'facebook_app_secret' => ['nullable', 'string', 'max:200'],
            'pt_amount' => ['required', 'numeric', 'min:0', 'max:2500'],
            'pt_from' => ['required', 'numeric', 'min:0'],
            'indiamart_crm_key' => ['nullable', 'string', 'max:200'],
            'indiamart_campaign_id' => ['nullable', 'exists:campaigns,id'],
            'justdial_campaign_id' => ['nullable', 'exists:campaigns,id'],
            'webhook_campaign_id' => ['nullable', 'exists:campaigns,id'],
            'google_campaign_id' => ['nullable', 'exists:campaigns,id'],
            'google_lead_key' => ['nullable', 'string', 'max:100'],
            'click_to_call_url' => ['nullable', 'string', 'max:1000', 'starts_with:https://'],
            'click_to_call_method' => ['required', Rule::in(['GET', 'POST'])],
            'click_to_call_clear' => ['boolean'],
            'call_control_url' => ['nullable', 'string', 'max:1000', 'starts_with:https://'],
            'call_control_method' => ['required', Rule::in(['GET', 'POST'])],
            'call_control_clear' => ['boolean'],
            'ai_scoring_enabled' => ['boolean'],
            'deepgram_api_key' => ['nullable', 'string', 'max:200'],
            'sarvam_api_key' => ['nullable', 'string', 'max:200'],
            'anthropic_api_key' => ['nullable', 'string', 'max:300'],
        ]);

        foreach (
            [
                'operator',
                'work_start',
                'work_end',
                'lunch_minutes',
                'facebook_campaign_id',
                'pt_amount',
                'pt_from',
                'indiamart_campaign_id',
                'justdial_campaign_id',
                'webhook_campaign_id',
                'google_campaign_id',
                'ai_scoring_enabled',
                'click_to_call_method',
                'call_control_method',
            ] as $key
        ) {
            Setting::put($key, $data[$key] ?? null);
        }
        // Secrets: saved encrypted, only when a new value is typed (an empty box keeps the saved one).
        foreach (['click_to_call', 'call_control'] as $name) {
            if (! empty($data[$name.'_url'])) {
                try {
                    UrlDialer::assertPublicHttps(preg_replace('/\{[a-z]+\}/', '1', $data[$name.'_url']));
                } catch (RuntimeException $e) {
                    return back()->withErrors([$name.'_url' => $e->getMessage()]);
                }
            }
            if (! empty($data[$name.'_clear'])) {
                Setting::put($name.'_url', null);
            }
        }
        foreach (
            [
                'click_to_call_url',
                'call_control_url',
                'indiamart_crm_key',
                'google_lead_key',
                'deepgram_api_key',
                'sarvam_api_key',
                'anthropic_api_key',
            ] as $key
        ) {
            if (! empty($data[$key])) {
                Setting::putSecret($key, $data[$key]);
            }
        }
        Setting::put('facebook_verify_token', $data['facebook_verify_token'] ?: Str::random(24));
        if (! empty($data['facebook_page_token'])) {
            Setting::putSecret('facebook_page_token', $data['facebook_page_token']);
        }
        if (! empty($data['facebook_app_secret'])) {
            Setting::putSecret('facebook_app_secret', $data['facebook_app_secret']);
        }

        return back()->with('success', __('Settings saved.'));
    }

    /** Paste numbers (one per line or comma separated) to add them to the Do-Not-Disturb list. */
    public function addDnd(Request $request): RedirectResponse
    {
        $request->validate(['numbers' => ['required', 'string', 'max:200000']]);
        $phones = collect(preg_split('/[\s,;]+/', $request->input('numbers')))
            ->map(fn ($p) => Phone::clean($p))
            ->filter(fn ($p) => Phone::isValid($p))
            ->unique();

        foreach ($phones as $phone) {
            DndNumber::firstOrCreate(['phone' => $phone], ['reason' => 'Added by Admin']);
        }
        $flagged = Lead::whereIn('phone', $phones)->update(['is_dnd' => true]);

        return back()->with('success', "{$phones->count()} numbers on the DND list. $flagged existing leads flagged.");
    }

    public function addHoliday(Request $request): RedirectResponse
    {
        Holiday::create(
            $request->validate([
                'date' => ['required', 'date', 'unique:holidays,date'],
                'name' => ['required', 'string', 'max:80'],
            ]),
        );

        return back()->with('success', 'Holiday added.');
    }

    public function removeHoliday(Holiday $holiday): RedirectResponse
    {
        $holiday->delete();

        return back();
    }
}
