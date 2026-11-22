<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppAdvert;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Admin → App banners: pictures and small videos on the agent app's home screen. */
class AdvertController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Adverts', ['adverts' => AppAdvert::latest('id')->get()->map->toListArray()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,mp4,webm', 'max:20480'],
        ]);
        $file = $request->file('file');
        AppAdvert::create([
            'title' => $data['title'],
            'kind' => str_starts_with((string) $file->getMimeType(), 'video/') ? 'video' : 'image',
            'path' => $file->store('adverts/'.tenant('id'), 'local'),
        ]);

        return back()->with('success', __('Saved'));
    }

    public function update(Request $request, AppAdvert $advert): RedirectResponse
    {
        $advert->update(
            $request->validate(['title' => ['required', 'string', 'max:120'], 'is_active' => ['required', 'boolean']]),
        );

        return back()->with('success', __('Saved'));
    }

    public function destroy(AppAdvert $advert): RedirectResponse
    {
        $advert->delete();

        return back()->with('success', __('Deleted.'));
    }

    /** The picture or video, for everyone logged in to this Admin's account. */
    public function file(AppAdvert $advert): BinaryFileResponse
    {
        $path = Storage::disk('local')->path($advert->path);
        abort_unless(is_file($path), 404);

        return response()->file($path, ['Cache-Control' => 'private, max-age=86400']);
    }
}
