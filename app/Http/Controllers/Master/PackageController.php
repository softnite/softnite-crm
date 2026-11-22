<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Central\Package;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Master Admin: the plans sold to Admins. */
class PackageController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('master/Packages', [
            'packages' => Package::withCount('tenants')->orderBy('price_per_agent')->get(),
            'features' => Package::FEATURES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Package::create($this->validated($request));

        return back()->with('success', 'Package added.');
    }

    public function update(Request $request, Package $package): RedirectResponse
    {
        $package->update($this->validated($request));

        return back()->with('success', 'Package saved.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'price_per_agent' => ['required', 'numeric', 'min:0'],
            'price_per_ai_agent' => ['required', 'numeric', 'min:0'],
            'price_per_minute_human' => ['required', 'numeric', 'min:0', 'max:1000'],
            'price_per_minute_ai' => ['required', 'numeric', 'min:0', 'max:1000'],
            'max_agents' => ['required', 'integer', 'min:1'],
            'included_incoming' => ['required', 'integer', 'min:0', 'max:10000'],
            'included_outgoing' => ['required', 'integer', 'min:0', 'max:10000'],
            'price_extra_incoming' => ['required', 'numeric', 'min:0', 'max:100000'],
            'price_extra_outgoing' => ['required', 'numeric', 'min:0', 'max:100000'],
            'maintenance_fee' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'recording_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'features' => ['array'],
            'features.*' => [Rule::in(array_keys(Package::FEATURES))],
            'is_active' => ['boolean'],
        ]);
    }
}
