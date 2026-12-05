@extends('emails.layout')
@section('content')
    <p>{{ $locale === 'ar' ? 'مرحبًا ' . $name . '،' : 'Hello ' . $name . ',' }}</p>
    <p>{{ $locale === 'ar' ? 'تم استلام دفعتك بنجاح. شكرًا لك.' : 'Your payment was received successfully. Thank you.' }}</p>
    <table role="presentation" width="100%" style="font-size:14px;margin:18px 0;">
        <tr><td style="padding:6px 0;color:#64748b;">{{ $locale === 'ar' ? 'الفاتورة' : 'Invoice' }}</td><td align="end">{{ $number }}</td></tr>
        <tr><td style="padding:6px 0;color:#64748b;">{{ $locale === 'ar' ? 'المبلغ' : 'Amount' }}</td><td align="end"><strong>{{ $amount }} {{ $currency }}</strong></td></tr>
        <tr><td style="padding:6px 0;color:#64748b;">{{ $locale === 'ar' ? 'التاريخ' : 'Date' }}</td><td align="end">{{ $paid_at }}</td></tr>
    </table>
    <p style="text-align:center;margin:22px 0;">
        <a href="{{ $url }}" style="background:#2563eb;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:10px;display:inline-block;">
            {{ $locale === 'ar' ? 'فتح الفواتير' : 'Open invoices' }}
        </a>
    </p>
@endsection
