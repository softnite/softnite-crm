<?php

namespace App\Http\Controllers\Master;

use App\Exports\AdminsExport;
use App\Http\Controllers\Controller;
use App\Models\Central\MasterAuditLog;
use App\Models\Central\Package;
use App\Models\Central\PhoneNumber;
use App\Models\Central\SoftnitePartner;
use App\Models\Central\Tenant;
use App\Models\User;
use App\Services\Billing\YearlyMaintenance;
use App\Services\Numbers\NumberAssigner;
use App\Services\Tenants\CreateAdmin;
use App\Support\Pincode;
use App\Support\TrustedDevices;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Master Admin: add / edit Admins (customer companies), and "Login as Admin" for support. */
class AdminController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('master/Admins', [
            'admins' => Tenant::with(['package:id,name', 'softnitePartner:id,name', 'phoneNumbers:id,number,direction,tenant_id'])
                ->orderBy('company_name')
                ->get()
                ->map(
                    fn (Tenant $t) => [
                        'partner_id' => $t->softnite_partner_id,
                        'partner' => $t->softnitePartner?->name,
                        'id' => $t->id,
                        'company_name' => $t->company_name,
                        'contact_person' => $t->contact_person,
                        'mobile' => $t->mobile,
                        'email' => $t->email,
                        'package_id' => $t->package_id,
                        'package' => $t->package?->name,
                        'expiry_date' => $t->expiry_date?->toDateString(),
                        'status' => $t->status,
                        'address' => $t->billing_address,
                        'pincode' => $t->billing_pincode,
                        'state' => $t->billing_state,
                        'gstin' => $t->billing_gstin,
                        'incoming_ids' => $t->phoneNumbers->where('direction', PhoneNumber::IN)->pluck('id')->values(),
                        'outgoing_ids' => $t->phoneNumbers->where('direction', PhoneNumber::OUT)->pluck('id')->values(),
                        'logo' => $t->logoUrl(),
                        'balance' => (float) $t->wallet_balance,
                        'video_enabled' => (bool) $t->video_enabled,
                        'video_rate' => (float) $t->video_rate_per_minute,
                    ],
                ),
            'packages' => Package::where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
            'canLoginAs' => (bool) config('crm.master_login_as'),
            'states' => array_values(config('crm.gst_states')),
            // Free numbers, and those already given (shown only on their own Admin's form)
            'numbers' => PhoneNumber::where(fn ($q) => $q->where('is_active', true)->orWhereNotNull('tenant_id'))
                ->orderBy('number')
                ->get(['id', 'number', 'direction', 'operator', 'tenant_id']),
            'partners' => SoftnitePartner::where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'city']),
        ]);
    }

    /** Full address + optional GSTIN — printed on Softnite's GST bills (wallet recharge, renewal). */
    private function addressRules(): array
    {
        return [
            'address' => ['required', 'string', 'max:300'],
            'pincode' => ['required', 'digits:6'],
            'state' => ['required', Rule::in(array_values(config('crm.gst_states')))],
            'gstin' => ['nullable', 'string', 'size:15', 'regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/i'],
            'softnite_partner_id' => ['nullable', 'exists:softnite_partners,id'],
            'incoming_ids' => ['present', 'array'],
            'incoming_ids.*' => ['integer', 'exists:phone_numbers,id'],
            'outgoing_ids' => ['present', 'array'],
            'outgoing_ids.*' => ['integer', 'exists:phone_numbers,id'],
        ];
    }

    /** The GSTIN's first 2 digits are the state code; they must match the chosen state. */
    private function billingFields(array $data): array
    {
        $gstin = ! empty($data['gstin']) ? strtoupper($data['gstin']) : null;
        if ($gstin && (config('crm.gst_states')[substr($gstin, 0, 2)] ?? null) !== $data['state']) {
            throw ValidationException::withMessages(['gstin' => __('This GSTIN belongs to another state.')]);
        }

        return [
            'softnite_partner_id' => $data['softnite_partner_id'] ?? null,
            'billing_name' => $data['company_name'],
            'billing_address' => $data['address'],
            'billing_pincode' => $data['pincode'],
            'billing_state' => $data['state'],
            'billing_gstin' => $gstin,
        ];
    }

    private function giveNumbers(Tenant $tenant, array $data, NumberAssigner $numbers): void
    {
        $numbers->sync($tenant, PhoneNumber::IN, $data['incoming_ids']);
        $numbers->sync($tenant, PhoneNumber::OUT, $data['outgoing_ids']);
    }

    public function store(
        Request $request,
        CreateAdmin $creator,
        NumberAssigner $numbers,
        YearlyMaintenance $maintenance,
    ): RedirectResponse {
        $data = $request->validate([
            'code' => ['required', 'alpha_num:ascii', 'lowercase', 'max:20', 'unique:tenants,id'],
            'company_name' => ['required', 'string', 'max:150'],
            'contact_person' => ['required', 'string', 'max:120'],
            'mobile' => ['required', 'digits:10'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email'), Rule::unique('login_directory', 'login')],
            'package_id' => ['nullable', 'exists:packages,id'],
            'expiry_date' => ['nullable', 'date'],
            'password' => ['required', 'string', 'min:8'],
            ...$this->addressRules(),
        ]);
        $billing = $this->billingFields($data);
        $numbers->assertFree(PhoneNumber::IN, $data['incoming_ids']);
        $numbers->assertFree(PhoneNumber::OUT, $data['outgoing_ids']);

        $tenant = $creator->create($data, $data['password']);
        $tenant->update($billing);
        $this->giveNumbers($tenant, $data, $numbers);
        rescue(fn () => $maintenance->daily(Tenant::findOrFail($tenant->id))); // the first bill; else the nightly run makes it
        MasterAuditLog::record('admin_created', $tenant->id, $tenant->company_name);

        return back()->with('success', "Admin {$tenant->company_name} created. Login: {$tenant->email}");
    }

    public function update(Request $request, Tenant $tenant, NumberAssigner $numbers): RedirectResponse
    {
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:150'],
            'contact_person' => ['required', 'string', 'max:120'],
            'mobile' => ['required', 'digits:10'],
            'package_id' => ['nullable', 'exists:packages,id'],
            'expiry_date' => ['nullable', 'date'],
            'status' => ['required', Rule::in(['active', 'suspended'])],
            ...$this->addressRules(),
        ]);
        $tenant->update(
            collect($data)
                ->only(['company_name', 'contact_person', 'mobile', 'package_id', 'expiry_date', 'status'])
                ->all() + $this->billingFields($data),
        );
        $this->giveNumbers($tenant, $data, $numbers);
        MasterAuditLog::record('admin_updated', $tenant->id, "status {$data['status']}");

        return back()->with('success', 'Saved.');
    }

    /** State (and district) of a PIN code, filled in while the Master Admin types it. */
    public function pincode(string $pincode): JsonResponse
    {
        $found = Pincode::find($pincode);

        return $found ? response()->json($found) : response()->json(['message' => __('PIN code not found.')], 404);
    }

    /** All Admins with their details as an Excel file (agents counted in each Admin's own database). */
    public function export(): BinaryFileResponse
    {
        MasterAuditLog::record('admins_exported', null, 'Admins exported to Excel');

        return Excel::download(new AdminsExport, 'softnite-crm-admins-'.now()->format('Y-m-d').'.xlsx');
    }

    /** Logo of the Admin: shown on every screen of that Admin, its agents' app and the browser tab. PNG / JPG / WebP. */
    public function logo(Request $request, Tenant $tenant): RedirectResponse
    {
        if ($request->boolean('remove')) {
            $tenant->logo_path && Storage::disk('public')->delete($tenant->logo_path);
            $tenant->update(['logo_path' => null]);

            return back()->with('success', __('Logo removed.'));
        }
        $request->validate([
            'logo' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:max_width=2000,max_height=2000'],
        ]);
        $tenant->logo_path && Storage::disk('public')->delete($tenant->logo_path);
        $path = $request
            ->file('logo')
            ->storeAs('logos', $tenant->id.'-'.Str::random(8).'.'.$request->file('logo')->extension(), 'public');
        $tenant->update(['logo_path' => $path]);
        MasterAuditLog::record('logo_changed', $tenant->id, 'Logo updated');

        return back()->with('success', __('Logo saved.'));
    }

    /** Master Admin sets a new password for the Admin's main login (and can switch off its 2-step code if the phone is lost). */
    public function resetPassword(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'disable_two_factor' => ['boolean'],
        ]);
        $tenant->run(function () use ($data) {
            $admin = User::where('role', User::ADMIN)->orderBy('id')->firstOrFail();
            $admin
                ->forceFill(
                    ['password' => $data['password']] +
                        (! empty($data['disable_two_factor'])
                            ? [
                                'two_factor_secret' => null,
                                'two_factor_recovery_codes' => null,
                                'two_factor_confirmed_at' => null,
                            ]
                            : []),
                )
                ->save();
        });
        TrustedDevices::forgetUser('tenant:'.$tenant->id, null); // every trusted computer of this Admin logs in again
        MasterAuditLog::record(
            'admin_password_reset',
            $tenant->id,
            ! empty($data['disable_two_factor']) ? 'Password reset + 2-step off' : 'Password reset',
        );

        return back()->with('success', __('New password saved. Tell it to the Admin.'));
    }

    /** Support: open the Admin's account as their Admin user. Written to master_audit_logs. */
    public function loginAs(Request $request, Tenant $tenant): RedirectResponse
    {
        abort_unless(config('crm.master_login_as'), 403, 'Login as Admin is switched off.');

        $masterId = $request->user()->id;
        MasterAuditLog::record('login_as', $tenant->id, 'Opened the Admin account for support');

        tenancy()->initialize($tenant);
        $admin = User::where('role', User::ADMIN)->orderBy('id')->firstOrFail();

        Auth::login($admin);
        $request->session()->regenerate();
        $request->session()->put(['auth_scope' => 'tenant:'.$tenant->id, 'impersonator_id' => $masterId]);

        return redirect('/admin');
    }

    public function stopLoginAs(Request $request): RedirectResponse
    {
        $masterId = $request->session()->pull('impersonator_id');
        abort_unless($masterId, 403);

        tenancy()->end();
        Auth::loginUsingId($masterId);
        $request->session()->regenerate();
        $request->session()->put('auth_scope', 'central');

        return redirect('/master/admins');
    }
}
