<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Support\Menus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Documents (TDS certificates, KYC, agreements).
 *   upload / delete  → Admin only
 *   download         → Admin (a sub-admin needs the documents menu), or the agent / partner the document belongs to
 * Files are stored privately under documents/{admin code}/ — there is no public link.
 */
class DocumentController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'owner_type' => ['required', Rule::in(['user', 'partner'])],
            'owner_id' => ['required', 'integer'],
            'type' => ['required', Rule::in(array_keys(Document::TYPES))],
            'title' => ['required', 'string', 'max:150'],
            'period' => ['nullable', 'string', 'max:20'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);
        $path = $request->file('file')->store('documents/'.tenant('id'), 'local');
        Document::create([...collect($data)->except('file')->all(), 'path' => $path, 'uploaded_by' => $request->user()->id]);

        return back()->with('success', __('Document uploaded.'));
    }

    public function download(Request $request, Document $document): StreamedResponse
    {
        $user = $request->user();
        $allowed =
            ($user->isManager() && Menus::allows($user, 'documents')) ||
            ($document->owner_type === 'user' && $document->owner_id === $user->id) ||
            ($document->owner_type === 'partner' && $user->isPartner() && $document->owner_id === $user->partner_id);
        abort_unless($allowed, 403);

        return Storage::disk('local')->download(
            $document->path,
            $document->title.'.'.pathinfo($document->path, PATHINFO_EXTENSION),
        );
    }

    public function destroy(Document $document): RedirectResponse
    {
        Storage::disk('local')->delete($document->path);
        $document->delete();

        return back()->with('success', __('Document removed.'));
    }
}
