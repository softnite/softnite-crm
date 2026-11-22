<?php

namespace App\Http\Controllers;

use App\Models\Central\Tenant;
use App\Models\Signup;
use App\Models\SitePage;
use App\Support\Languages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Public website of an Admin: /site/{code}/{page?}  and the "join us" form /site/{code}/join.
 * No login. Opens that Admin's database only to read published pages / save a signup.
 */
class PublicSiteController extends Controller
{
    public function show(string $code, ?string $slug = null): Response
    {
        $tenant = Tenant::where('id', $code)->where('status', 'active')->firstOrFail();

        // Stay inside the Admin's database until the page is sent (the page data is read while rendering).
        tenancy()->initialize($tenant);

        $pages = SitePage::where('is_published', true)
            ->orderBy('sort')
            ->get(['slug', 'title']);
        $page =
            SitePage::where('is_published', true)
                ->where('slug', $slug ?? 'home')
                ->first() ?? SitePage::where('is_published', true)->orderBy('sort')->first();

        return Inertia::render('site/Page', [
            'code' => $tenant->id,
            'company' => $tenant->company_name,
            'pages' => $pages,
            'page' => $page,
            'languages' => Languages::options(),
            'states' => array_values(config('crm.gst_states')),
        ]);
    }

    public function join(Request $request, string $code): RedirectResponse
    {
        $tenant = Tenant::where('id', $code)->where('status', 'active')->firstOrFail();
        $data = $request->validate([
            'type' => ['required', Rule::in(['agent', 'partner'])],
            'name' => ['required', 'string', 'max:120'],
            'mobile' => ['required', 'digits:10'],
            'email' => ['nullable', 'email', 'max:150'],
            'city' => ['nullable', 'string', 'max:80'],
            'company' => ['nullable', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
            'state' => ['nullable', 'string', 'max:60'],
            'agents_needed' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'experience' => ['nullable', 'string', 'max:100'],
            'languages' => ['array'],
            'languages.*' => [Rule::in(Languages::codes())],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);
        $tenant->run(fn () => Signup::create($data));

        return back()->with('success', __('Thank you! We will call you soon.'));
    }
}
