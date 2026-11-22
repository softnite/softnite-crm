<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Partner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Bills to partners with GST. Number: {CODE}/{financial year}/0001. */
class InvoiceController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Invoices', [
            'invoices' => Invoice::with('partner:id,name')->latest('date')->latest('id')->paginate(30),
            'partners' => Partner::where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
            'gstPercent' => config('crm.gst_percent'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'partner_id' => ['required', 'exists:partners,id'],
            'date' => ['required', 'date'],
            'period' => ['nullable', 'string', 'max:60'],
            'gst_percent' => ['required', 'numeric', 'min:0', 'max:28'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.description' => ['required', 'string', 'max:200'],
            'items.*.qty' => ['required', 'numeric', 'min:0'],
            'items.*.rate' => ['required', 'numeric', 'min:0'],
        ]);

        $invoice = new Invoice($data + ['number' => $this->nextNumber(), 'status' => 'unpaid']);
        $invoice->calculate()->save();

        return redirect("/admin/invoices/{$invoice->id}")->with(
            'success',
            __('Invoice :number made.', ['number' => $invoice->number]),
        );
    }

    public function markPaid(Invoice $invoice): RedirectResponse
    {
        $invoice->update(['status' => 'paid', 'paid_at' => now()]);

        return back()->with('success', __('Marked as paid.'));
    }

    /** Printable invoice (Admin, or the partner for its own invoice). */
    public function show(Request $request, Invoice $invoice): Response
    {
        $user = $request->user();
        abort_if($user->isPartner() && $invoice->partner_id !== $user->partner_id, 403);
        $invoice->load('partner');

        return Inertia::render('accounts/Invoice', [
            'invoice' => $invoice,
            'company' => tenant('company_name'),
            'companyEmail' => tenant('email'),
            'companyMobile' => tenant('mobile'),
        ]);
    }

    private function nextNumber(): string
    {
        $fyStart = now()->month >= 4 ? now()->year : now()->year - 1;
        $fy = substr((string) $fyStart, 2).'-'.substr((string) ($fyStart + 1), 2);
        $prefix = strtoupper(substr((string) tenant('id'), 0, 4));
        $n = Invoice::where('number', 'like', "$prefix/$fy/%")->count() + 1;

        return sprintf('%s/%s/%04d', $prefix, $fy, $n);
    }
}
