@extends('emails.layout')
@section('content')
    <p>{{ $locale === 'ar' ? 'مرحبًا ' . $name . '،' : 'Hello ' . $name . ',' }}</p>
    <h2 style="font-size:18px;margin:14px 0;">{{ $title }}</h2>
    <div style="font-size:15px;line-height:1.9;">{!! nl2br(e($body)) !!}</div>
@endsection
