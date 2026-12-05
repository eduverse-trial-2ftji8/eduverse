@extends('emails.layout')
@section('content')
    <p>{{ $locale === 'ar' ? 'مرحبًا ' . $name . '،' : 'Hello ' . $name . ',' }}</p>
    <p>{{ $locale === 'ar' ? 'وصلنا طلب لإعادة تعيين كلمة المرور لحسابك.' : 'We received a request to reset your password.' }}</p>
    <p style="text-align:center;margin:26px 0;">
        <a href="{{ $url }}" style="background:#2563eb;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:10px;display:inline-block;">
            {{ $locale === 'ar' ? 'تعيين كلمة مرور جديدة' : 'Set a new password' }}
        </a>
    </p>
    <p style="font-size:13px;color:#64748b;">
        {{ $locale === 'ar' ? 'الرابط صالح لمدة ' . $minutes . ' دقيقة. لو لم تطلب ذلك تجاهل الرسالة.' : 'This link is valid for ' . $minutes . ' minutes. If you did not request it, ignore this email.' }}
    </p>
@endsection
