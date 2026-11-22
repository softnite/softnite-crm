<?php

namespace App\Http\Controllers;

use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Leave. One controller for both sides:
 *   agent   → asks for leave, sees own requests, can cancel one that is still pending
 *   manager → sees every request, approves or rejects with a note
 * Approved leave is read by the attendance report (L = paid, U = unpaid) and so by payroll.
 */
class LeaveController extends Controller
{
    public function index(Request $request): Response
    {
        $me = $request->user();
        $leaves = LeaveRequest::with(['user:id,name', 'decider:id,name'])
            ->when($me->isAgent(), fn ($q) => $q->where('user_id', $me->id))
            // Managers see only agents they employ; Softnite-payroll agents' leave goes to the Master Admin.
            ->when(! $me->isAgent(), fn ($q) => $q->payrollBy(User::PAYROLL_ADMIN))
            ->when(! $me->isAgent() && $request->input('status'), fn ($q, $s) => $q->where('status', $request->input('status')))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return Inertia::render($me->isAgent() ? 'agent/Leave' : 'admin/Leaves', [
            'leaves' => $leaves->through(fn (LeaveRequest $l) => $l->toListArray()),
            'base' => '/admin/leaves',
            'kinds' => LeaveRequest::KINDS,
            'filters' => $request->only('status'),
            'pendingCount' => LeaveRequest::where('status', 'pending')
                ->when($me->isAgent(), fn ($q) => $q->where('user_id', $me->id), fn ($q) => $q->payrollBy(User::PAYROLL_ADMIN))
                ->count(),
        ]);
    }

    /** Agent asks for leave. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'from_date' => ['required', 'date', 'after_or_equal:today'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date', 'before:'.now()->addYear()->toDateString()],
            'kind' => ['required', Rule::in(array_keys(LeaveRequest::KINDS))],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $me = $request->user();

        $overlaps = LeaveRequest::where('user_id', $me->id)
            ->whereIn('status', ['pending', 'approved'])
            ->where('from_date', '<=', $data['to_date'])
            ->where('to_date', '>=', $data['from_date'])
            ->exists();
        if ($overlaps) {
            return back()->withErrors(['from_date' => __('You already asked for leave on these dates.')]);
        }

        LeaveRequest::create([...$data, 'user_id' => $me->id, 'status' => 'pending']);

        return back()->with('success', __('Leave request sent.'));
    }

    /** Agent cancels own pending request. */
    public function cancel(Request $request, LeaveRequest $leave): RedirectResponse
    {
        abort_unless($leave->user_id === $request->user()->id && $leave->status === 'pending', 403);
        $leave->update(['status' => 'cancelled']);

        return back()->with('success', __('Leave request cancelled.'));
    }

    /** Manager approves or rejects. */
    public function decide(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected'])],
            'note' => ['nullable', 'string', 'max:300'],
        ]);
        abort_unless($leave->status === 'pending' || $leave->status === 'approved', 422);
        abort_if($leave->user?->isSoftnitePayroll(), 403, 'This agent is on Softnite payroll — the Master Admin decides.');

        $leave->update([...$data, 'decided_by' => $request->user()->id, 'decided_at' => now()]);

        return back()->with('success', $data['status'] === 'approved' ? __('Leave approved.') : __('Leave rejected.'));
    }

    /** For the agent home: open requests count. Kept here so the rule lives in one place. */
    public static function pendingFor(User $user): int
    {
        return LeaveRequest::where('user_id', $user->id)->where('status', 'pending')->count();
    }
}
