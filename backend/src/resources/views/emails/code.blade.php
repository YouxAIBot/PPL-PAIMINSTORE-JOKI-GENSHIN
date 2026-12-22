<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
</head>
<body style="margin:0;padding:24px;background:#f8fafc;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;background:#ffffff;border:1px solid #e2e8f0;border-radius:16px;">
                    <tr>
                        <td style="padding:32px;">
                            <p style="margin:0 0 24px;font-size:20px;font-weight:bold;color:#2f4b8f;">Paiminstore</p>
                            <p style="margin:0 0 12px;font-size:16px;">Halo {{ $name }},</p>
                            <p style="margin:0 0 24px;font-size:16px;line-height:1.5;">{{ $intro }}</p>
                            <p style="margin:0 0 24px;padding:16px;background:#e8f0fc;border-radius:12px;text-align:center;font-size:32px;font-weight:bold;letter-spacing:8px;color:#2f4b8f;">{{ $code }}</p>
                            <p style="margin:0 0 12px;font-size:14px;line-height:1.5;color:#64748b;">Kode berlaku {{ $minutes }} menit. Jangan berikan kode ini ke siapa pun, termasuk admin.</p>
                            <p style="margin:0;font-size:14px;line-height:1.5;color:#64748b;">{{ $ignore }}</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
