{{-- Softnite's GST bill for a wallet recharge (made into a PDF by App\Services\Billing\WalletRecharge::pdf). --}}
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    * { font-family: 'DejaVu Sans', sans-serif; }
    body { font-size: 11px; color: #1f2937; margin: 0; }
    .head { border-bottom: 3px solid #F23E31; padding-bottom: 10px; margin-bottom: 14px; }
    .brand { font-size: 20px; font-weight: bold; color: #F23E31; }
    .muted { color: #6b7280; }
    .title { font-size: 16px; font-weight: bold; text-align: right; }
    table { width: 100%; border-collapse: collapse; }
    .grid td { vertical-align: top; width: 50%; padding: 0 0 12px; }
    .lines th { background: #F23E31; color: #fff; text-align: left; padding: 6px; font-size: 10px; }
    .lines td { padding: 6px; border-bottom: 1px solid #f1d4d2; }
    .r { text-align: right; }
    .totals td { padding: 4px 6px; }
    .grand td { font-size: 13px; font-weight: bold; border-top: 2px solid #F23E31; }
    .stamp { display: inline-block; padding: 4px 10px; border: 2px solid; font-weight: bold; font-size: 13px; }
    .paid { color: #15803d; border-color: #15803d; }
    .unpaid { color: #b45309; border-color: #b45309; }
    .cancelled { color: #9b1c1c; border-color: #9b1c1c; }
    .foot { margin-top: 24px; font-size: 9px; color: #6b7280; }
</style>
</head>
<body>
@php $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); @endphp
<table class="head"><tr>
    <td>
        <div class="brand">{{ $seller['seller_name'] }}</div>
        @if ($seller['seller_address'])<div class="muted">{{ $seller['seller_address'] }}</div>@endif
        <div class="muted">
            @if ($seller['seller_state']){{ $seller['seller_state'] }}@endif
            @if ($seller['seller_gstin']) · GSTIN {{ $seller['seller_gstin'] }}@endif
        </div>
        <div class="muted">
            @if ($seller['seller_email']){{ $seller['seller_email'] }}@endif
            @if ($seller['seller_phone']) · {{ $seller['seller_phone'] }}@endif
        </div>
    </td>
    <td class="r">
        <div class="title">{{ $seller['seller_gstin'] ? 'TAX INVOICE' : 'INVOICE' }}</div>
        <div><b>{{ $inv->invoice_no }}</b></div>
        <div class="muted">Date {{ $inv->invoice_date->format('d M Y') }}</div>
        <div style="margin-top:6px"><span class="stamp {{ $inv->status }}">{{ strtoupper($inv->status) }}</span></div>
    </td>
</tr></table>

<table class="grid"><tr>
    <td>
        <div class="muted">Bill to</div>
        <b>{{ $inv->company_name }}</b>
        @if ($inv->gstin)<div>GSTIN {{ $inv->gstin }}</div>@endif
        @if ($inv->address)<div class="muted">{{ $inv->address }}</div>@endif
        @if ($inv->state)<div class="muted">Place of supply: {{ $inv->state }}</div>@endif
        <div class="muted">{{ $inv->email }} @if ($inv->mobile) · {{ $inv->mobile }} @endif</div>
    </td>
    <td class="r">
        @if ($inv->status === 'paid')
            <div class="muted">Paid on</div>
            <b>{{ $inv->paid_at?->format('d M Y') }}</b>
            <div class="muted">{{ \App\Models\Central\WalletInvoice::METHODS[$inv->payment_method] ?? $inv->payment_method }} {{ $inv->payment_reference ? '· '.$inv->payment_reference : '' }}</div>
        @endif
    </td>
</tr></table>

<table class="lines">
    <thead><tr><th>Description</th><th>SAC</th><th class="r">Qty</th><th class="r">Amount</th></tr></thead>
    <tbody>
    <tr>
        <td>
            @if ($inv->kind === 'renewal')
                <b>Softnite CRM — {{ $inv->package_name }} plan</b><br>
                <span class="muted">{{ $inv->seats }} human{{ $inv->ai_seats ? ' + '.$inv->ai_seats.' AI' : '' }} agents × {{ $inv->months }} month(s) · {{ $inv->period_from?->format('d M Y') }} to {{ $inv->period_to?->format('d M Y') }}</span>
            @else
                <b>Softnite CRM — wallet recharge</b><br>
                <span class="muted">Prepaid credit for paid services (video calls); ₹{{ number_format((float) $inv->taxable, 2) }} is added to the wallet when paid</span>
            @endif
        </td>
        <td>{{ $seller['sac_code'] }}</td>
        <td class="r">{{ $inv->kind === 'renewal' ? $inv->months : 1 }}</td>
        <td class="r">₹{{ number_format((float) $inv->taxable, 2) }}</td>
    </tr>
    </tbody>
</table>

<table class="totals" style="width:45%; margin-left:55%; margin-top:8px">
    <tr><td>Taxable value</td><td class="r">₹{{ number_format((float) $inv->taxable, 2) }}</td></tr>
    @if ((float) $inv->igst > 0)
        <tr><td>IGST {{ $pct($inv->gst_rate) }}%</td><td class="r">₹{{ number_format((float) $inv->igst, 2) }}</td></tr>
    @else
        <tr><td>CGST {{ $pct($inv->gst_rate / 2) }}%</td><td class="r">₹{{ number_format((float) $inv->cgst, 2) }}</td></tr>
        <tr><td>SGST {{ $pct($inv->gst_rate / 2) }}%</td><td class="r">₹{{ number_format((float) $inv->sgst, 2) }}</td></tr>
    @endif
    <tr class="grand"><td>Total</td><td class="r">₹{{ number_format((float) $inv->total, 2) }}</td></tr>
</table>

@if ($inv->status === 'unpaid' && $inv->razorpay_link_url)
    <p style="margin-top:18px">Pay online: <b>{{ $inv->razorpay_link_url }}</b></p>
@endif
@if ($inv->notes)<p class="muted" style="margin-top:12px">{!! nl2br(e($inv->notes)) !!}</p>@endif

<div class="foot">This is a computer-generated invoice.</div>
</body>
</html>