@extends('emails.layout')
@section('content')
    <p>{{ $locale === 'ar' ? 'مبروك ' . $name . '،' : 'Congratulations ' . $name . ',' }}</p>
    <p>{{ $locale === 'ar' ? 'أصدرنا شهادتك للكورس: ' . $course : 'Your certificate has been issued for: ' . $course }}</p>
    <p style="font-size:13px;color:#64748b;">{{ $locale === 'ar' ? 'الرقم التسلسلي: ' : 'Serial: ' }}{{ $serial }}</p>
    <p style="text-align:center;margin:22px 0;">
        <a href="{{ $url }}" style="background:#2563eb;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:10px;display:inline-block;">
            {{ $locale === 'ar' ? 'تحميل الشهادة' : 'Download certificate' }}
        </a>
    </p>
@endsection
