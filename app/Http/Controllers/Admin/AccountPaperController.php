<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ArrayExport;
use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Admin → Agent and partner documents by month and year: payment slips and statements for agents (seen in the agent
 * app), invoices, statements, credit notes and money receipts for partners (seen in the partner portal).
 */
class AccountPaperController extends Controller
{
    public function index(Request $request): Response
    {
        $who = $this->who($request);

        return Inertia::render('admin/AccountPapers', [
            'who' => $who,
            'papers' => $this->query($request, $who)->latest('id')->paginate(30)->withQueryString(),
            'types' => Document::ACCOUNT_TYPES[$who],
            'owners' => $who === 'user'
                    ? User::where('role', User::AGENT)
                        ->orderBy('name')
                        ->get(['id', 'name', 'agent_code as code'])
                    : Partner::orderBy('name')->get(['id', 'name', 'code']),
            'filters' => $request->only('search', 'month', 'year', 'type'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $who = $this->who($request);
        $data = $request->validate([
            'owner_id' => [
                'required',
                $who === 'user' ? Rule::exists('users', 'id')->where('role', User::AGENT) : 'exists:partners,id',
            ],
            'type' => ['required', Rule::in(array_keys(Document::ACCOUNT_TYPES[$who]))],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2020,2100'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,xlsx,xls', 'max:10240'],
        ]);
        Document::create([
            'owner_type' => $who,
            'owner_id' => $data['owner_id'],
            'type' => $data['type'],
            'title' => Document::ACCOUNT_TYPES[$who][$data['type']],
            'month' => $data['month'],
            'year' => $data['year'],
            'period' => sprintf('%02d/%d', $data['month'], $data['year']),
            'path' => $request->file('file')->store('documents/'.tenant('id'), 'local'),
            'uploaded_by' => $request->user()->id,
        ]);

        return back()->with('success', __('Document uploaded.'));
    }

    public function export(Request $request): BinaryFileResponse
    {
        $who = $this->who($request);
        $rows = $this->query($request, $who)
            ->get()
            ->map(
                fn (Document $d) => [
                    $d->owner_code,
                    $d->owner_name,
                    Document::ACCOUNT_TYPES[$who][$d->type] ?? $d->type,
                    $d->month,
                    $d->year,
                    $d->created_at?->format('d-m-Y H:i'),
                ],
            )
            ->all();

        return Excel::download(
            new ArrayExport(['ID', 'Name', 'Document', 'Month', 'Year', 'Uploaded on'], $rows),
            $who === 'user' ? 'agent-documents.xlsx' : 'partner-documents.xlsx',
        );
    }

    private function who(Request $request): string
    {
        return $request->input('who') === 'partner' ? 'partner' : 'user';
    }

    /** Documents with their owner's name and ID (owner_name, owner_code). */
    private function query(Request $request, string $who): Builder
    {
        $table = $who === 'user' ? 'users' : 'partners';
        $code = $who === 'user' ? 'agent_code' : 'code';
        $search = trim((string) $request->input('search'));

        return Document::query()
            ->join($table, "$table.id", '=', 'documents.owner_id')
            ->where('documents.owner_type', $who)
            ->whereNotNull('documents.month')
            ->select('documents.*', "$table.name as owner_name", "$table.$code as owner_code")
            ->when(
                $search !== '',
                fn ($q) => $q->where(
                    fn ($w) => $w->where("$table.name", 'like', "%$search%")->orWhere("$table.$code", 'like', "%$search%"),
                ),
            )
            ->when($request->input('type'), fn ($q, $type) => $q->where('documents.type', $type))
            ->when($request->input('month'), fn ($q, $month) => $q->where('documents.month', $month))
            ->when($request->input('year'), fn ($q, $year) => $q->where('documents.year', $year));
    }
}
