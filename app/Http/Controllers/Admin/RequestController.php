<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ArrayExport;
use App\Http\Controllers\Controller;
use App\Models\Signup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Admin → New registrations from the website (partners and agents): status with a remark, follow-up time, Excel. */
class RequestController extends Controller
{
    public function index(Request $request): Response
    {
        $type = $request->input('type') === Signup::AGENT ? Signup::AGENT : Signup::PARTNER;

        return Inertia::render('admin/Requests', [
            'type' => $type,
            'requests' => $this->query($request, $type)->paginate(30)->withQueryString(),
            'statuses' => Signup::STATUSES[$type],
            'filters' => $request->only('search', 'status'),
            'due' => Signup::due()->count(),
            'openCounts' => Signup::where('status', 'open')
                ->groupBy('type')
                ->selectRaw('type, COUNT(*) AS total')
                ->pluck('total', 'type'),
        ]);
    }

    public function update(Request $request, Signup $signup): RedirectResponse
    {
        $data = $request->validate(
            [
                'status' => ['required', Rule::in(array_keys(Signup::STATUSES[$signup->type]))],
                'remark' => ['required', 'string', 'max:1000'],
                'follow_up_at' => ['nullable', 'required_if:status,rescheduled', 'date', 'after:now'],
            ],
            ['remark.required' => __('Write a remark.')],
        );
        $signup->update([
            'status' => $data['status'],
            'remark' => $data['remark'],
            'status_at' => now(),
            'follow_up_at' => $data['status'] === 'rescheduled' ? $data['follow_up_at'] : null,
        ]);

        return back()->with('success', __('Saved.'));
    }

    public function export(Request $request): BinaryFileResponse
    {
        $type = $request->input('type') === Signup::AGENT ? Signup::AGENT : Signup::PARTNER;
        $extra = $type === Signup::PARTNER ? 'agents_needed' : 'experience';
        $rows = $this->query($request, $type)
            ->get()
            ->map(
                fn (Signup $s) => [
                    $s->created_at?->format('d-m-Y H:i'),
                    $s->name,
                    $s->company,
                    $s->mobile,
                    $s->email,
                    $s->address,
                    $s->city,
                    $s->state,
                    $s->{$extra},
                    implode(', ', $s->languages ?? []),
                    $s->message,
                    Signup::STATUSES[$type][$s->status] ?? $s->status,
                    $s->remark,
                    $s->follow_up_at?->format('d-m-Y H:i'),
                    $s->status_at?->format('d-m-Y H:i'),
                ],
            )
            ->all();

        return Excel::download(
            new ArrayExport(
                [
                    'Date',
                    'Name',
                    'Company',
                    'Mobile',
                    'Email',
                    'Address',
                    'City',
                    'State',
                    $type === Signup::PARTNER ? 'Agents needed' : 'Experience',
                    'Languages',
                    'Message',
                    'Status',
                    'Remark',
                    'Follow up',
                    'Changed on',
                ],
                $rows,
            ),
            "new-$type-requests.xlsx",
        );
    }

    private function query(Request $request, string $type): Builder
    {
        $search = trim((string) $request->input('search'));

        return Signup::where('type', $type)
            ->when(
                $search !== '',
                fn ($q) => $q->where(
                    fn ($w) => $w
                        ->where('name', 'like', "%$search%")
                        ->orWhere('mobile', 'like', "%$search%")
                        ->orWhere('email', 'like', "%$search%")
                        ->orWhere('company', 'like', "%$search%")
                        ->orWhere('state', 'like', "%$search%"),
                ),
            )
            ->when($request->input('status'), fn ($q, $status) => $q->where('status', $status))
            ->latest('id');
    }
}
