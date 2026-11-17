<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Central\MasterAuditLog;
use App\Models\Central\SoftnitePartner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Master Admin → Partners: Softnite's partners (resellers / referrers). Added once, then picked on each Admin. */
class PartnerController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('master/Partners', [
            'partners' => SoftnitePartner::withCount('tenants')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $partner = SoftnitePartner::create($this->validated($request));
        MasterAuditLog::record('partner_added', null, $partner->name);

        return back()->with('success', __('Partner :name added.', ['name' => $partner->name]));
    }

    public function update(Request $request, SoftnitePartner $partner): RedirectResponse
    {
        $partner->update($this->validated($request, $partner));

        return back()->with('success', __('Saved.'));
    }

    private function validated(Request $request, ?SoftnitePartner $partner = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('softnite_partners', 'name')->ignore($partner)],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'mobile' => ['nullable', 'digits:10'],
            'email' => ['nullable', 'email', 'max:150'],
            'city' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ]);
    }
}
