<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Signup;
use App\Models\SitePage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The Admin's public website: edit pages, and see "join us" signups from it. */
class SiteController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Website', [
            'pages' => SitePage::orderBy('sort')->get(),
            'signups' => Signup::latest()->limit(100)->get(),
            'siteUrl' => rtrim(config('app.url'), '/').'/site/'.tenant('id'),
        ]);
    }

    public function savePage(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'id' => ['nullable', 'exists:site_pages,id'],
            'slug' => ['required', 'alpha_dash:ascii', 'max:60', Rule::unique('site_pages')->ignore($request->input('id'))],
            'title' => ['required', 'string', 'max:150'],
            'body' => ['nullable', 'string', 'max:20000'],
            'is_published' => ['boolean'],
            'sort' => ['integer', 'min:0'],
        ]);
        SitePage::updateOrCreate(['id' => $data['id'] ?? null], collect($data)->except('id')->all());

        return back()->with('success', __('Page saved.'));
    }

    public function signupStatus(Request $request, Signup $signup): RedirectResponse
    {
        $signup->update($request->validate(['status' => ['required', Rule::in(['new', 'approved', 'rejected'])]]));

        return back();
    }
}
