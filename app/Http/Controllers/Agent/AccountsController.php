<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Payslip;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Agent app: my salary slips and my documents (TDS certificates etc.). */
class AccountsController extends Controller
{
    public function index(Request $request): Response
    {
        $me = $request->user();

        return Inertia::render('agent/Salary', [
            'payslips' => Payslip::where('user_id', $me->id)
                ->latest('month')
                ->limit(24)
                ->get(['id', 'month', 'gross', 'net', 'status', 'paid_at']),
            'documents' => Document::where('owner_type', 'user')
                ->where('owner_id', $me->id)
                ->latest()
                ->get(['id', 'type', 'title', 'period']),
            'documentTypes' => Document::TYPES,
        ]);
    }
}
