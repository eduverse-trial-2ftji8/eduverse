@extends('emails.layout')
@section('content')
    <p>{{ $locale === 'ar' ? 'مرحبًا ' . $name . '،' : 'Hello ' . $name . ',' }}</p>
    <p>{{ $locale === 'ar' ? 'رد جديد على تذكرة الدعم: ' . $subject : 'New reply on your support ticket: ' . $subject }}</p>
    <blockquote style="border-inline-start:3px solid #2563eb;padding-inline-start:12px;color:#334155;">{!! nl2br(e($body)) !!}</blockquote>
    <p style="text-align:center;margin:22px 0;">
        <a href="{{ $url }}" style="background:#2563eb;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:10px;display:inline-block;">
            {{ $locale === 'ar' ? 'فتح التذكرة' : 'Open ticket' }}
        </a>
    </p>
@endsection
