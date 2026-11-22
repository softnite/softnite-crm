{{-- Email of one notification (App\Mail\AlertMail). --}}
<div style="font-family: Arial, sans-serif; color: #1f2937; max-width: 520px">
    <h2 style="color: #F23E31; margin: 0 0 12px">{{ $company }}</h2>
    <p>{{ $text }}</p>
    <p><a href="{{ url('/login') }}" style="color: #F23E31">{{ url('/') }}</a></p>
</div>
