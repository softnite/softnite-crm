{{-- Email with Softnite's bill (App\Mail\SoftniteBill); the PDF is attached. --}}
<div style="font-family: Arial, sans-serif; color: #1f2937; max-width: 520px">
    <h2 style="color: #F23E31; margin: 0 0 12px">{{ $sellerName }}</h2>
    <p>Dear {{ $invoice->company_name }},</p>
    <p>Bill <b>{{ $invoice->invoice_no }}</b> of {{ $invoice->invoice_date->format('d M Y') }} is attached: <b>₹{{ number_format((float) $invoice->total, 2) }}</b> (with GST).</p>
    @if ($invoice->status === 'unpaid')
        @if ($invoice->due_date)<p>Please pay by {{ $invoice->due_date->format('d M Y') }}.</p>@endif
        @if ($invoice->razorpay_link_url)
            <p><a href="{{ $invoice->razorpay_link_url }}" style="background: #F23E31; color: #fff; padding: 12px 24px; border-radius: 24px; text-decoration: none">Pay ₹{{ number_format((float) $invoice->total, 2) }}</a></p>
            <p style="font-size: 12px; color: #6b7280">{{ match ($invoice->kind) { 'renewal' => 'Your plan is renewed by itself when the payment arrives.', 'maintenance' => 'One more year is added by itself when the payment arrives.', default => 'The wallet is recharged by itself when the payment arrives.' } }}</p>
        @endif
    @endif
</div>
