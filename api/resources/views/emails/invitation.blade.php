@extends('emails.layout')
@section('content')
    <p>{{ $locale === 'ar' ? 'مرحبًا،' : 'Hello,' }}</p>
    <p>
        {{ $locale === 'ar'
            ? 'دعاك ' . $inviter . ' للانضمام إلى مساحة تعليمية على EDUVERSE بدور: ' . $role
            : $inviter . ' invited you to join a teaching workspace on EDUVERSE with the role: ' . $role }}
    </p>
    <p style="text-align:center;margin:26px 0;">
        <a href="{{ $accept_url }}" style="background:#2563eb;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:10px;display:inline-block;">
            {{ $locale === 'ar' ? 'قبول الدعوة' : 'Accept invitation' }}
        </a>
    </p>
    <p style="font-size:13px;color:#64748b;">
        {{ $locale === 'ar' ? 'الدعوة صالحة لمدة 7 أيام. سجّل الدخول بنفس البريد الإلكتروني أولًا.' : 'This invitation is valid for 7 days. Sign in with this email address first.' }}
    </p>
@endsection
