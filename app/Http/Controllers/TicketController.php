<?php

namespace App\Http\Controllers;

use App\Exports\ArrayExport;
use App\Models\PartnerService;
use App\Models\Ticket;
use App\Models\TicketReply;
use App\Services\Partners\ServiceRequests;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Service requests. One controller for both sides:
 *   partner  → sees only its own requests and makes new ones
 *   manager  → sees every request and changes its status, always with a remark
 */
class TicketController extends Controller
{
    private const FILTERS = ['search', 'status', 'type', 'from', 'to'];

    public function __construct(private ServiceRequests $requests) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render($user->isPartner() ? 'partner/Tickets' : 'admin/Tickets', [
            'tickets' => $this->query($request)
                ->latest('id')
                ->paginate(30)
                ->withQueryString()
                ->through(fn (Ticket $ticket) => $ticket->toListArray()),
            'types' => Ticket::TYPES,
            'statuses' => Ticket::STATUSES,
            'filters' => $request->only(self::FILTERS),
            'choices' => $user->isPartner()
                ? [
                    'services' => PartnerService::with('agentService')->get()->map->toOption(),
                    'agents' => $user->partner?->agents()->get(['users.id', 'users.name', 'users.agent_code']) ?? [],
                    'numbers' => $this->requests->freeNumbers(),
                ]
                : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate($this->requests->rules((string) $request->input('type'), $user->partner));
        $ticket = $this->requests->create($user->partner, $user, $data);

        return back()->with('success', __('Request sent. Ticket ID: :no', ['no' => $ticket->ticket_no]));
    }

    public function update(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(Ticket::TYPES[$ticket->type]['answers']))],
            'remark' => ['required', 'string', 'max:2000'],
        ]);
        try {
            $this->requests->changeStatus($ticket, $request->user(), $data['status'], $data['remark']);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Saved.'));
    }

    public function export(Request $request): BinaryFileResponse
    {
        $rows = $this->query($request)
            ->latest('id')
            ->get()
            ->map(
                fn (Ticket $t) => [
                    $t->ticket_no,
                    $t->created_at?->format('d-m-Y H:i'),
                    $t->partner?->name,
                    $t->subject,
                    $this->detailsText($t),
                    Ticket::STATUSES[$t->status] ?? $t->status,
                    $t->replies->map(fn (TicketReply $r) => "{$r->created_at} {$r->status}: {$r->body}")->implode("\n"),
                ],
            )
            ->all();

        return Excel::download(
            new ArrayExport(['Ticket ID', 'Date', 'Partner', 'Request', 'Details', 'Status', 'Remarks'], $rows),
            'service-requests.xlsx',
        );
    }

    /** A partner's own requests only. */
    private function query(Request $request): Builder
    {
        $user = $request->user();

        return Ticket::filtered($request->only(self::FILTERS))
            ->with('partner:id,name,code', 'replies.user:id,name')
            ->when($user->isPartner(), fn ($q) => $q->where('partner_id', $user->partner_id));
    }

    private function detailsText(Ticket $ticket): string
    {
        $details = $ticket->details ?? [];

        return match (true) {
            isset($details['services']) => collect($details['services'])
                ->map(fn (array $s) => "{$s['name']} {$s['grade']} ₹{$s['price']}")
                ->implode(', '),
            isset($details['agent']) => "{$details['agent']['name']} ({$details['agent']['code']})",
            isset($details['number']) => (string) $details['number'],
            default => '',
        };
    }
}
