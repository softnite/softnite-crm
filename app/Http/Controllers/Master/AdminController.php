<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Central\MasterAuditLog;
use App\Models\Central\Package;
use App\Models\Central\Tenant;
use App\Models\User;
use App\Services\Tenants\CreateAdmin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Master Admin: add / edit Admins (customer companies), and "Login as Admin" for support. */
class AdminController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('master/Admins', [
            'admins' => Tenant::with('package:id,name')->orderBy('company_name')->get()->map(fn (Tenant $t) => [
                'id' => $t->id,
                'company_name' => $t->company_name,
                'contact_person' => $t->contact_person,
                'mobile' => $t->mobile,
                'email' => $t->email,
                'package_id' => $t->package_id,
                'package' => $t->package?->name,
                'expiry_date' => $t->expiry_date?->toDateString(),
                'status' => $t->status,
                'balance' => (float) $t->wallet_balance,
                'video_enabled' => (bool) $t->video_enabled,
                'video_rate' => (float) $t->video_rate_per_minute,
            ]),
            'packages' => Package::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'canLoginAs' => (bool) config('crm.master_login_as'),
        ]);
    }

    public function store(Request $request, CreateAdmin $creator): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'alpha_num:ascii', 'lowercase', 'max:20', 'unique:tenants,id'],
            'company_name' => ['required', 'string', 'max:150'],
            'contact_person' => ['required', 'string', 'max:120'],
            'mobile' => ['required', 'digits:10'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email'), Rule::unique('login_directory', 'login')],
            'package_id' => ['nullable', 'exists:packages,id'],
            'expiry_date' => ['nullable', 'date'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $tenant = $creator->create($data, $data['password']);
        MasterAuditLog::record('admin_created', $tenant->id, $tenant->company_name);

        return back()->with('success', "Admin {$tenant->company_name} created. Login: {$tenant->email}");
    }

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:150'],
            'contact_person' => ['required', 'string', 'max:120'],
            'mobile' => ['required', 'digits:10'],
            'package_id' => ['nullable', 'exists:packages,id'],
            'expiry_date' => ['nullable', 'date'],
            'status' => ['required', Rule::in(['active', 'suspended'])],
        ]);
        $tenant->update($data);
        MasterAuditLog::record('admin_updated', $tenant->id, "status {$data['status']}");

        return back()->with('success', 'Saved.');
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
