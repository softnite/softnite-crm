<?php

namespace App\Http\Controllers\Master;

use App\Exports\ArrayExport;
use App\Http\Controllers\Controller;
use App\Models\Central\MasterAuditLog;
use App\Models\Central\PhoneNumber;
use App\Models\Central\Tenant;
use App\Services\Numbers\NumberAssigner;
use App\Services\Numbers\NumberUpload;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Master Admin → Mobile numbers: every number Softnite owns and which Admin has it.
 * Upload from Excel, add, edit, switch on / off, release. Only a free number can be deleted.
 */
class NumberController extends Controller
{
    private const FILTERS = ['search', 'direction', 'state', 'tenant'];

    public function index(Request $request): Response
    {
        return Inertia::render('master/Numbers', [
            'numbers' => PhoneNumber::with('tenant:id,company_name')
                ->filtered($request->only(self::FILTERS))
                ->orderBy('number')
                ->paginate(50)
                ->withQueryString()
                ->through(
                    fn (PhoneNumber $n) => [
                        ...$n->only('id', 'number', 'direction', 'operator', 'remark', 'is_active', 'tenant_id'),
                        'admin' => $n->tenant?->company_name,
                        'assigned_at' => $n->assigned_at?->toDateString(),
                    ],
                ),
            'totals' => [
                'all' => PhoneNumber::count(),
                'assigned' => PhoneNumber::whereNotNull('tenant_id')->count(),
                'free' => PhoneNumber::free()->count(),
                'off' => PhoneNumber::where('is_active', false)->count(),
            ],
            'admins' => Tenant::orderBy('company_name')->get(['id', 'company_name']),
            'filters' => $request->only(self::FILTERS),
            'uploadProblems' => session('uploadProblems', []),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $number = PhoneNumber::create($this->validated($request) + ['is_active' => true]);
        MasterAuditLog::record('number_added', null, $number->number);

        return back()->with('success', __('Number :number added.', ['number' => $number->number]));
    }

    public function update(Request $request, PhoneNumber $number): RedirectResponse
    {
        $data = $this->validated($request, $number);
        $changesNumber = $data['number'] !== $number->number || $data['direction'] !== $number->direction;
        if ($changesNumber && $number->isAssigned()) {
            throw ValidationException::withMessages([
                'number' => __('This number is given to an Admin. Release it first to change it.'),
            ]);
        }
        $number->update($data);
        MasterAuditLog::record('number_updated', $number->tenant_id, $number->number);

        return back()->with('success', __('Saved.'));
    }

    public function toggle(PhoneNumber $number, NumberAssigner $assigner): RedirectResponse
    {
        $number->update(['is_active' => ! $number->is_active]);
        $assigner->copyActive($number);
        MasterAuditLog::record($number->is_active ? 'number_on' : 'number_off', $number->tenant_id, $number->number);

        return back()->with('success', $number->is_active ? __('Number switched on.') : __('Number switched off.'));
    }

    public function release(PhoneNumber $number, NumberAssigner $assigner): RedirectResponse
    {
        $assigner->release($number);

        return back()->with('success', __('Number :number is free now.', ['number' => $number->number]));
    }

    public function destroy(PhoneNumber $number): RedirectResponse
    {
        if ($number->isAssigned()) {
            return back()->with('error', __('This number is given to an Admin. Release it first.'));
        }
        $number->delete();
        MasterAuditLog::record('number_deleted', null, $number->number);

        return back()->with('success', __('Number deleted.'));
    }

    public function import(Request $request, NumberUpload $upload): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120']]);
        $result = $upload->import($request->file('file'));
        MasterAuditLog::record('numbers_uploaded', null, "{$result['added']} added");

        return back()
            ->with('success', __(':count numbers added.', ['count' => $result['added']]))
            ->with('uploadProblems', array_slice($result['problems'], 0, 50));
    }

    /** The empty Excel file to fill in and upload. */
    public function template(): BinaryFileResponse
    {
        return Excel::download(
            new ArrayExport(
                ['number', 'type', 'operator', 'remark'],
                [['9876543210', 'incoming', 'Vodafone Idea', ''], ['9876543211', 'outgoing', 'Vodafone Idea', '']],
            ),
            'mobile-numbers-template.xlsx',
        );
    }

    public function export(Request $request): BinaryFileResponse
    {
        $rows = PhoneNumber::with('tenant:id,company_name')
            ->filtered($request->only(self::FILTERS))
            ->orderBy('number')
            ->get()
            ->map(
                fn (PhoneNumber $n) => [
                    $n->number,
                    PhoneNumber::DIRECTIONS[$n->direction],
                    $n->operator,
                    $n->remark,
                    $n->is_active ? 'Active' : 'Off',
                    $n->tenant?->company_name ?? 'Free',
                    $n->assigned_at?->format('d-m-Y'),
                ],
            )
            ->all();

        return Excel::download(
            new ArrayExport(['Number', 'Type', 'Operator', 'Remark', 'Status', 'Given to', 'Given on'], $rows),
            'mobile-numbers-'.now()->format('Y-m-d').'.xlsx',
        );
    }

    private function validated(Request $request, ?PhoneNumber $number = null): array
    {
        $request->merge(['number' => NumberUpload::cleanNumber((string) $request->input('number'))]);

        return $request->validate(
            [
                'number' => ['required', 'digits_between:8,15', Rule::unique(PhoneNumber::class, 'number')->ignore($number)],
                'direction' => ['required', Rule::in(array_keys(PhoneNumber::DIRECTIONS))],
                'operator' => ['nullable', 'string', 'max:40'],
                'remark' => ['nullable', 'string', 'max:150'],
            ],
            ['number.unique' => __('This number is already in the list.')],
        );
    }
}
