<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\Ticket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Service requests (tickets). One controller for both sides:
 *   partner  → sees and opens only its own tickets
 *   manager  → sees every ticket, replies, changes the status
 */
class TicketController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $tickets = Ticket::with(['partner:id,name', 'campaign:id,name', 'author:id,name'])
            ->withCount('replies')
            ->when($user->isPartner(), fn ($q) => $q->where('partner_id', $user->partner_id))
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('updated_at')
            ->paginate(30)
            ->withQueryString();

        return Inertia::render($user->isPartner() ? 'partner/Tickets' : 'admin/Tickets', [
            'tickets' => $tickets,
            'categories' => Ticket::CATEGORIES,
            'campaigns' => Campaign::when($user->isPartner(), fn ($q) => $q->where('partner_id', $user->partner_id))
                ->orderBy('name')
                ->get(['id', 'name']),
            'filters' => $request->only('status'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:200'],
            'category' => ['required', Rule::in(array_keys(Ticket::CATEGORIES))],
            'priority' => ['required', Rule::in(['low', 'normal', 'high'])],
            'campaign_id' => ['nullable', 'exists:campaigns,id'],
            'body' => ['required', 'string', 'max:5000'],
        ]);
        $ticket = Ticket::create([...$data, 'partner_id' => $user->partner_id, 'created_by' => $user->id, 'status' => 'open']);
        $ticket->replies()->create(['user_id' => $user->id, 'body' => $data['body']]);

        return redirect($this->base($request)."/tickets/{$ticket->id}")->with('success', __('Ticket sent.'));
    }

    public function show(Request $request, Ticket $ticket): Response
    {
        $this->authorizeTicket($request, $ticket);
        $ticket->load(['partner:id,name', 'campaign:id,name', 'replies.user:id,name,role']);

        return Inertia::render($request->user()->isPartner() ? 'partner/TicketShow' : 'admin/TicketShow', [
            'ticket' => $ticket,
            'categories' => Ticket::CATEGORIES,
        ]);
    }

    public function reply(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->authorizeTicket($request, $ticket);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'status' => ['nullable', Rule::in(['open', 'in_progress', 'closed'])],
        ]);
        $ticket->replies()->create(['user_id' => $request->user()->id, 'body' => $data['body']]);

        // Only the call center changes the status; a partner reply re-opens a closed ticket.
        $status = $request->user()->isPartner()
            ? ($ticket->status === 'closed'
                ? 'open'
                : $ticket->status)
            : $data['status'] ?? $ticket->status;
        $ticket->update(['status' => $status]);
        $ticket->touch();

        return back()->with('success', __('Reply sent.'));
    }

    private function authorizeTicket(Request $request, Ticket $ticket): void
    {
        $user = $request->user();
        abort_if($user->isPartner() && $ticket->partner_id !== $user->partner_id, 403);
    }

    private function base(Request $request): string
    {
        return $request->user()->isPartner() ? '/partner' : '/admin';
    }
}
