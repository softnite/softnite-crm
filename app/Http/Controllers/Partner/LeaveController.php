<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Partner portal → Leave requests of the partner's own agents: approve or reject.
 * Leave of agents on Softnite's payroll is decided by the Master Admin, so it is not listed here.
 */
class LeaveController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('admin/Leaves', [
            'base' => '/partner/leaves',
            'leaves' => $this->mine($request)
                ->with(['user:id,name', 'decider:id,name'])
                ->when($request->input('status'), fn ($q, $status) => $q->where('status', $status))
                ->latest('id')
                ->paginate(30)
                ->withQueryString()
                ->through(fn (LeaveRequest $leave) => $leave->toListArray()),
            'kinds' => LeaveRequest::KINDS,
            'filters' => $request->only('status'),
            'pendingCount' => $this->mine($request)->where('status', 'pending')->count(),
        ]);
    }

    public function decide(Request $request, int $leave): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected'])],
            'note' => ['nullable', 'string', 'max:300'],
        ]);
        $row = $this->mine($request)
            ->whereIn('status', ['pending', 'approved'])
            ->findOrFail($leave);
        $row->update([...$data, 'decided_by' => $request->user()->id, 'decided_at' => now()]);

        return back()->with('success', $data['status'] === 'approved' ? __('Leave approved.') : __('Leave rejected.'));
    }

    private function mine(Request $request): Builder
    {
        return LeaveRequest::payrollBy(User::PAYROLL_ADMIN)->whereHas(
            'user',
            fn ($agent) => $agent->where('partner_id', $request->user()->partner_id)->where('role', User::AGENT),
        );
    }
}
