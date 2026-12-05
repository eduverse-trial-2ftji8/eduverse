@extends('emails.layout')
@section('content')
    <p>{{ $locale === 'ar' ? 'مرحبًا ' . $name . '،' : 'Hello ' . $name . ',' }}</p>
    <p>{{ $locale === 'ar' ? 'تم إصدار فاتورة جديدة لحسابك.' : 'A new invoice has been issued for your account.' }}</p>
    <table role="presentation" width="100%" style="font-size:14px;margin:18px 0;">
        <tr><td style="padding:6px 0;color:#64748b;">{{ $locale === 'ar' ? 'رقم الفاتورة' : 'Invoice' }}</td><td align="end">{{ $number }}</td></tr>
        <tr><td style="padding:6px 0;color:#64748b;">{{ $locale === 'ar' ? 'الإجمالي' : 'Total' }}</td><td align="end"><strong>{{ $total }} {{ $currency }}</strong></td></tr>
        @if($due_at)
        <tr><td style="padding:6px 0;color:#64748b;">{{ $locale === 'ar' ? 'تاريخ الاستحقاق' : 'Due date' }}</td><td align="end">{{ $due_at }}</td></tr>
        @endif
    </table>
    <p style="text-align:center;margin:22px 0;">
        <a href="{{ $url }}" style="background:#2563eb;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:10px;display:inline-block;">
            {{ $locale === 'ar' ? 'عرض الفاتورة والدفع' : 'View and pay' }}
        </a>
    </p>
@endsection
