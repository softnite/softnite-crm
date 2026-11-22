<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Central\GroupCallUsage;
use App\Models\Central\MasterAuditLog;
use App\Models\Central\PlatformSetting;
use App\Models\Central\Tenant;
use App\Services\Ai\Sarvam;
use App\Services\Billing\ServicePrices;
use App\Services\Video\LiveKit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Master Admin → Paid services: Softnite's keys at LiveKit (group video) and Sarvam (recordings in another language),
 * the price Admins pay for each from the wallet, and the group video minutes used this month.
 */
class PaidServiceController extends Controller
{
    public function index(): Response
    {
        $names = Tenant::pluck('company_name', 'id');

        return Inertia::render('master/PaidServices', [
            'settings' => [
                'url' => LiveKit::url(),
                'api_key' => PlatformSetting::get('livekit_api_key', ''),
                'secret_saved' => filled(PlatformSetting::get('livekit_api_secret')),
                'monthly_minutes' => LiveKit::monthlyLimit(),
                'group_video_ready' => LiveKit::isReady(),
                'price_group_video' => ServicePrices::general(ServicePrices::GROUP_VIDEO),
                'sarvam_ready' => Sarvam::isReady(),
                'price_recording' => ServicePrices::general(ServicePrices::RECORDING),
            ],
            'used' => GroupCallUsage::thisMonth(),
            'usage' => GroupCallUsage::where('month', now()->format('Y-m'))
                ->orderByDesc('person_minutes')
                ->get()
                ->map(
                    fn (GroupCallUsage $row) => [
                        'admin' => $names[$row->tenant_id] ?? $row->tenant_id,
                        'minutes' => $row->person_minutes,
                    ],
                ),
        ]);
    }

    public function saveGroupVideo(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'url' => ['nullable', 'string', 'max:200', 'regex:/^wss:\/\/[a-z0-9.-]+(:\d+)?$/i'],
            'api_key' => ['nullable', 'required_with:url', 'string', 'max:100'],
            'api_secret' => [
                'nullable',
                'string',
                'max:200',
                Rule::requiredIf(filled($request->input('url')) && blank(PlatformSetting::get('livekit_api_secret'))),
            ],
            'monthly_minutes' => ['required', 'integer', 'min:0', 'max:100000000'],
            'price_group_video' => ['required', 'numeric', 'min:0', 'max:1000'],
        ]);
        PlatformSetting::put('livekit_url', $data['url'] ?? null);
        PlatformSetting::put('livekit_api_key', $data['api_key'] ?? null);
        PlatformSetting::put('livekit_monthly_minutes', $data['monthly_minutes']);
        PlatformSetting::put(ServicePrices::GROUP_VIDEO, $data['price_group_video']);
        if (filled($data['api_secret'] ?? null)) {
            PlatformSetting::put('livekit_api_secret', $data['api_secret'], secret: true);
        }
        MasterAuditLog::record('group_video_settings', null, "Group video ₹{$data['price_group_video']} per person and minute");

        return back()->with('success', __('Saved.'));
    }

    public function saveRecording(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'sarvam_api_key' => ['nullable', 'string', 'max:200'],
            'price_recording' => ['required', 'numeric', 'min:0', 'max:1000'],
        ]);
        PlatformSetting::put(ServicePrices::RECORDING, $data['price_recording']);
        if (filled($data['sarvam_api_key'] ?? null)) {
            PlatformSetting::put('sarvam_api_key', $data['sarvam_api_key'], secret: true);
        }
        MasterAuditLog::record('recording_settings', null, "Recording ₹{$data['price_recording']} per minute");

        return back()->with('success', __('Saved.'));
    }

    public function testLiveKit(LiveKit $liveKit): RedirectResponse
    {
        try {
            [$ok, $message] = $liveKit->check();
        } catch (Throwable $e) {
            [$ok, $message] = [false, $e->getMessage()];
        }

        return back()->with($ok ? 'success' : 'error', $message);
    }

    /** One Admin's own prices (Admins → Wallet); empty = the general price. */
    public function ownPrices(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'price_group_video' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'price_recording' => ['nullable', 'numeric', 'min:0', 'max:1000'],
        ]);
        $tenant->update([
            'price_group_video' => $data['price_group_video'] ?? null,
            'price_recording' => $data['price_recording'] ?? null,
        ]);
        MasterAuditLog::record(
            'service_prices',
            $tenant->id,
            'group video '.($data['price_group_video'] ?? 'general').' · recording '.($data['price_recording'] ?? 'general'),
        );

        return back()->with('success', __('Saved.'));
    }
}
