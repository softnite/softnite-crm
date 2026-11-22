<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsAppMessage;
use App\Services\WhatsApp\MetaWhatsApp;
use App\Services\WhatsApp\WhatsAppAlerts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/** Admin → WhatsApp: the Admin's own Meta account, which notifications go out, test, and what was sent. */
class WhatsAppController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/WhatsApp', [
            'settings' => [
                'enabled' => (bool) Setting::get('whatsapp_enabled'),
                'phone_number_id' => Setting::get('whatsapp_phone_number_id', ''),
                'waba_id' => Setting::get('whatsapp_waba_id', ''),
                'template' => Setting::get('whatsapp_template', ''),
                'language' => Setting::get('whatsapp_language', 'en'),
                'kinds' => Setting::get('whatsapp_kinds', []),
                'token_saved' => (bool) Setting::get('whatsapp_token'),
            ],
            'kinds' => WhatsAppAlerts::KINDS,
            'messages' => WhatsAppMessage::with('user:id,name')
                ->latest('id')
                ->paginate(30)
                ->through(fn (WhatsAppMessage $message) => $message->toListArray()),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'phone_number_id' => ['nullable', 'required_if_accepted:enabled', 'digits_between:5,30'],
            'waba_id' => ['nullable', 'digits_between:5,30'],
            'token' => ['nullable', 'string', 'max:1000', Rule::requiredIf($request->boolean('enabled') && ! Setting::get('whatsapp_token'))],
            'template' => ['nullable', 'required_if_accepted:enabled', 'regex:/^[a-z0-9_]{1,100}$/'],
            'language' => ['required', 'regex:/^[a-z]{2}(_[A-Z]{2})?$/'],
            'kinds' => ['array'],
            'kinds.*' => [Rule::in(array_keys(WhatsAppAlerts::KINDS))],
        ]);
        foreach (['enabled', 'phone_number_id', 'waba_id', 'template', 'language', 'kinds'] as $key) {
            Setting::put("whatsapp_$key", $data[$key] ?? null);
        }
        if (! empty($data['token'])) {
            Setting::putSecret('whatsapp_token', $data['token']);
        }

        return back()->with('success', __('Settings saved.'));
    }

    /** Asks Meta if number, token and template are right. Nothing is sent. */
    public function check(MetaWhatsApp $meta): RedirectResponse
    {
        if (! Setting::get('whatsapp_token') || ! Setting::get('whatsapp_phone_number_id')) {
            return back()->with('error', __('Save the phone number ID and the token first.'));
        }
        [$ok, $message] = $meta->check();

        return back()->with($ok ? 'success' : 'error', $message);
    }

    /** One real message to a number the Admin types. */
    public function testMessage(Request $request, MetaWhatsApp $meta): RedirectResponse
    {
        $data = $request->validate(['phone' => ['required', 'regex:/^[6-9][0-9]{9}$/']]);
        if (! MetaWhatsApp::isReady()) {
            return back()->with('error', __('Save and switch on WhatsApp first.'));
        }
        /** @var User $me */
        $me = $request->user();
        try {
            $meta->sendTemplate($data['phone'], [$me->name, __('This is a test message.')]);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Test message sent.'));
    }
}
