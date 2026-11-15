<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Central\LoginDirectory;
use App\Models\Document;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Client companies (partners) and their logins to the partner portal. */
class PartnerController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Partners', [
            'partners' => Partner::withCount(['campaigns', 'tickets' => fn ($q) => $q->where('status', '!=', 'closed')])
                ->with('users:id,partner_id,name,email,is_active')->orderBy('name')->get()
                ->map(fn (Partner $p) => [...$p->toArray(), 'documents' => Document::where('owner_type', 'partner')->where('owner_id', $p->id)->latest()->get(['id', 'type', 'title', 'period'])]),
            'documentTypes' => Document::TYPES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Partner::create($this->validated($request));

        return back()->with('success', __('Partner added.'));
    }

    public function update(Request $request, Partner $partner): RedirectResponse
    {
        $partner->update($this->validated($request));

        return back()->with('success', __('Saved.'));
    }

    /** Give a person of the partner company a login to the partner portal. */
    public function addLogin(Request $request, Partner $partner): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users')],
            'password' => ['required', 'string', 'min:8'],
        ]);
        if (LoginDirectory::tenantFor($data['email'])) {
            throw ValidationException::withMessages(['email' => __('This login is already used. Choose another one.')]);
        }
        User::create($data + ['role' => User::PARTNER, 'partner_id' => $partner->id, 'takes_incoming' => false, 'takes_outgoing' => false]);

        return back()->with('success', __('Login created.'));
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'mobile' => ['nullable', 'digits:10'],
            'email' => ['nullable', 'email', 'max:150'],
            'gstin' => ['nullable', 'string', 'size:15'],
            'address' => ['nullable', 'string', 'max:500'],
            'state' => ['nullable', 'string', 'max:60'],
            'is_active' => ['boolean'],
        ]);
    }
}
