<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Imports\PlainRows;
use App\Models\Campaign;
use App\Models\Group;
use App\Models\VirtualNumber;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Virtual numbers from the operator. Add one by one, or upload the operator's Excel:
 * columns "number", "label" (optional), "group" (optional, group name).
 */
class NumberController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Numbers', [
            'numbers' => VirtualNumber::with('group:id,name')->orderBy('number')->get(),
            'groups' => Group::orderBy('name')->get(['id', 'name']),
            'campaigns' => Campaign::orderBy('name')->get(['id', 'name']),
            'limit' => tenant()->package?->max_numbers,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'number' => ['required', 'string', 'max:15'],
            'label' => ['nullable', 'string', 'max:80'],
            'group_id' => ['nullable', 'exists:groups,id'],
        ]);
        $data['number'] = $this->cleanNumber($data['number']);
        if (VirtualNumber::where('number', $data['number'])->exists()) {
            throw ValidationException::withMessages(['number' => 'This number is already added.']);
        }
        $this->checkLimit(1);
        VirtualNumber::create($data);

        return back()->with('success', 'Number added.');
    }

    public function update(Request $request, VirtualNumber $number): RedirectResponse
    {
        $number->update($request->validate([
            'label' => ['nullable', 'string', 'max:80'],
            'group_id' => ['nullable', 'exists:groups,id'],
            'is_active' => ['boolean'],
        ]));

        return back()->with('success', 'Saved.');
    }

    /** Save what each IVR key means for this number (must match the IVR set up at the operator). */
    public function saveIvr(Request $request, VirtualNumber $number): RedirectResponse
    {
        $data = $request->validate([
            'ivr_keys' => ['present', 'array', 'max:10'],
            'ivr_keys.*.key' => ['required', 'string', 'regex:/^[0-9]$/', 'distinct'],
            'ivr_keys.*.label' => ['required', 'string', 'max:40'],
            'ivr_keys.*.campaign_id' => ['nullable', 'exists:campaigns,id'],
            'ivr_keys.*.language' => ['nullable', Rule::in(array_keys(config('crm.languages')))],
        ]);
        $number->update(['ivr_keys' => array_values($data['ivr_keys']) ?: null]);

        return back()->with('success', __('IVR keys saved.'));
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120']]);

        $rows = Excel::toArray(new PlainRows, $request->file('file'))[0] ?? [];
        $headings = array_map(fn ($h) => Str::snake(trim((string) $h)), array_shift($rows) ?? []);
        $groups = Group::pluck('id', 'name')->mapWithKeys(fn ($id, $name) => [mb_strtolower($name) => $id]);
        $added = 0;

        foreach ($rows as $row) {
            $data = array_combine($headings, array_pad(array_slice($row, 0, count($headings)), count($headings), null));
            $number = $this->cleanNumber((string) ($data['number'] ?? $data['virtual_number'] ?? ''));
            if ($number === '' || VirtualNumber::where('number', $number)->exists()) {
                continue;
            }
            $this->checkLimit(1);
            VirtualNumber::create([
                'number' => $number,
                'label' => $data['label'] ?? null,
                'group_id' => $groups[mb_strtolower(trim((string) ($data['group'] ?? '')))] ?? null,
            ]);
            $added++;
        }

        return back()->with('success', "$added numbers added.");
    }

    /** Mobile numbers lose +91; landline / toll-free numbers keep their digits. */
    private function cleanNumber(string $raw): string
    {
        $clean = Phone::clean($raw);

        return strlen($clean) === 10 ? $clean : preg_replace('/\D/', '', $raw);
    }

    private function checkLimit(int $adding): void
    {
        $limit = tenant()->package?->max_numbers;
        if ($limit !== null && VirtualNumber::count() + $adding > $limit) {
            throw ValidationException::withMessages(['number' => "Your package allows $limit virtual numbers."]);
        }
    }
}
