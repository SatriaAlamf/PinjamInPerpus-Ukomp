<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }}</title>
</head>
<body style="margin:0;padding:0;background:#f4f6fb;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f4f6fb;padding:24px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:640px;background:#ffffff;border-radius:14px;overflow:hidden;">
                <tr>
                    <td style="padding:20px 24px;background:linear-gradient(120deg,#0b7a75,#095c88);color:#ffffff;">
                        <h1 style="margin:0;font-size:22px;line-height:1.3;">PinjamInPerpus</h1>
                        <p style="margin:6px 0 0;font-size:14px;opacity:0.9;">Sistem Notifikasi Perpustakaan</p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:24px;">
                        <p style="margin:0 0 14px;font-size:15px;">Halo {{ $member->name }},</p>
                        <h2 style="margin:0 0 12px;font-size:20px;color:#111827;">{{ $title }}</h2>
                        <p style="margin:0 0 18px;font-size:15px;line-height:1.65;">{{ $bodyMessage }}</p>

                        @if(!empty($payload['book_title']) || !empty($payload['due_date']) || !empty($payload['fine']))
                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e5e7eb;border-radius:10px;overflow:hidden;margin-bottom:20px;">
                            <tr>
                                <td style="padding:12px 14px;background:#f9fafb;font-weight:bold;">Ringkasan</td>
                            </tr>
                            <tr>
                                <td style="padding:12px 14px;font-size:14px;line-height:1.8;">
                                    @if(!empty($payload['book_title']))
                                        <div><strong>Judul Buku:</strong> {{ $payload['book_title'] }}</div>
                                    @endif
                                    @if(!empty($payload['due_date']))
                                        <div><strong>Jatuh Tempo:</strong> {{ \Carbon\Carbon::parse($payload['due_date'])->format('d M Y') }}</div>
                                    @endif
                                    @if(!empty($payload['fine']))
                                        <div><strong>Estimasi Denda:</strong> Rp {{ number_format((int) $payload['fine'], 0, ',', '.') }}</div>
                                    @endif
                                </td>
                            </tr>
                        </table>
                        @endif

                        <p style="margin:0;font-size:13px;color:#6b7280;">Pesan ini dikirim otomatis. Jangan membalas email ini.</p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:16px 24px;background:#f9fafb;font-size:12px;color:#6b7280;">
                        &copy; {{ now()->year }} PinjamInPerpus. All rights reserved.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
