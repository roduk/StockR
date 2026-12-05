{{--
    Email frame. Table markup and inline styles because mail clients ignore
    stylesheets. Colours are the Nocturne tokens written out as hex.
--}}
@php
    $font = "Poppins, -apple-system, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif";
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <title>{{ $subject ?? 'StockR' }}</title>
</head>
<body style="margin:0;padding:0;background:#0d121b;">
<span style="display:none;max-height:0;overflow:hidden;opacity:0;color:#0d121b;">{{ $preheader ?? '' }}</span>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#0d121b;">
    <tr>
        <td align="center" style="padding:32px 12px;">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#0a0e15;border-radius:12px;">
                <tr>
                    <td style="padding:34px 40px 40px;font-family:{{ $font }};font-size:14px;line-height:1.55;color:#e8ecf2;">
                        @if ($brand ?? true)
                            <div style="font-size:15px;font-weight:500;letter-spacing:-0.025em;color:#e8ecf2;margin:0 0 30px;">
                                StockR
                            </div>
                        @endif
                        {{ $slot }}
                        <div style="height:1px;background:#262e3a;margin:26px 0 16px;line-height:1px;font-size:1px;">&nbsp;</div>
                        <div style="font-size:11px;color:#858fa0;">{{ $footer }}</div>
                        @if ($mailFooter = \App\Support\Settings::get('mail_footer'))
                            <div style="font-size:11px;color:#858fa0;margin-top:8px;white-space:pre-line;">{{ $mailFooter }}</div>
                        @endif
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
