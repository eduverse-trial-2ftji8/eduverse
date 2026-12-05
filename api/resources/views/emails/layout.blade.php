<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <title>{{ $appName }}</title>
</head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:Tahoma,Arial,sans-serif;color:#0f172a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;padding:24px 0;">
    <tr>
        <td align="center">
            <table role="presentation" width="560" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:14px;padding:28px;">
                <tr>
                    <td style="padding-bottom:18px;border-bottom:1px solid #e2e8f0;">
                        <span style="font-size:20px;font-weight:bold;color:#2563eb;">{{ $appName }}</span>
                    </td>
                </tr>
                <tr>
                    <td style="padding-top:20px;font-size:15px;line-height:1.8;">
                        @yield('content')
                    </td>
                </tr>
                <tr>
                    <td style="padding-top:26px;border-top:1px solid #e2e8f0;font-size:12px;color:#64748b;">
                        {{ $locale === 'ar' ? 'هذه رسالة تلقائية من منصة EDUVERSE.' : 'This is an automated message from EDUVERSE.' }}
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
