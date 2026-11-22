<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\CallLog;
use App\Models\Central\PhoneNumber;
use App\Models\Central\Tenant;
use App\Models\Lead;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Master Admin home: only counts per Admin (agents, leads, calls this month).
 * Master Admin never sees an Admin's leads or recordings here.
 */
class DashboardController extends Controller
{
    public function index(): Response
    {
        $monthStart = now()->startOfMonth();

        $admins = Tenant::with('package:id,name')
            ->orderBy('company_name')
            ->get()
            ->map(function (Tenant $t) use ($monthStart) {
                $usage = $t->run(
                    fn () => [
                        'agents' => User::where('role', User::AGENT)->where('is_active', true)->count(),
                        'leads' => Lead::count(),
                        'calls_month' => CallLog::where('started_at', '>=', $monthStart)->count(),
                        'minutes_month' => (int) ceil(CallLog::where('started_at', '>=', $monthStart)->sum('total_seconds') / 60),
                    ],
                );

                return [
                    'id' => $t->id,
                    'company_name' => $t->company_name,
                    'package' => $t->package?->name,
                    'status' => $t->status,
                    'expiry_date' => $t->expiry_date?->toDateString(),
                    ...$usage,
                ];
            });

        return Inertia::render('master/Dashboard', [
            'numbers' => [
                'all' => PhoneNumber::count(),
                'assigned' => PhoneNumber::whereNotNull('tenant_id')->count(),
                'free' => PhoneNumber::free()->count(),
                'list' => PhoneNumber::whereNotNull('tenant_id')
                    ->with('tenant:id,company_name,softnite_partner_id', 'tenant.softnitePartner:id,name')
                    ->orderBy('tenant_id')
                    ->orderBy('number')
                    ->get()
                    ->map(
                        fn (PhoneNumber $n) => [
                            'number' => $n->number,
                            'direction' => $n->direction,
                            'is_active' => $n->is_active,
                            'admin' => $n->tenant?->company_name,
                            'partner' => $n->tenant?->softnitePartner?->name,
                            'assigned_at' => $n->assigned_at?->toDateString(),
                        ],
                    ),
            ],
            'admins' => $admins,
            'totals' => [
                'admins' => $admins->count(),
                'active' => $admins->where('status', 'active')->count(),
                'agents' => $admins->sum('agents'),
                'calls_month' => $admins->sum('calls_month'),
                'minutes_month' => $admins->sum('minutes_month'),
            ],
        ]);
    }
}
