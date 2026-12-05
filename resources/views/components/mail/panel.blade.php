@props(['rows'])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#1e2530;border-radius:8px;">
    <tr><td style="padding:14px 16px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:13px;">
            @foreach ($rows as $label => $value)
                <tr>
                    <td style="padding:4px 0;color:#97a1b1;">{{ $label }}</td>
                    <td align="right" style="padding:4px 0;color:#e8ecf2;">{{ $value }}</td>
                </tr>
            @endforeach
        </table>
    </td></tr>
</table>
