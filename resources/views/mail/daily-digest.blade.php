<x-mail.layout :subject="$subjectLine" :brand="false" :preheader="$preheader" :footer="'Daily at '.$site->digest_time.' for '.$site->name.'. Change this on the low stock page under Alert rules, or turn off alert mail on your account page.'">
    <h1 style="margin:0 0 4px;font-size:20px;font-weight:500;line-height:1.25;color:#e8ecf2;">Yesterday at {{ $site->name }}</h1>
    <div style="font-size:12.5px;color:#97a1b1;margin:0 0 20px;">{{ $day->format('l j F') }} · {{ number_format($skuCount) }} SKUs tracked</div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 24px;">
        <tr>
            @foreach ([['Checked in', $unitsIn, 'units'], ['Checked out', $unitsOut, 'units'], ['Low or out', $low->count(), $zero.' out of stock']] as [$kicker, $value, $meta])
                <td width="33%" style="padding:{{ $loop->first ? '0 5px 0 0' : ($loop->last ? '0 0 0 5px' : '0 5px') }};">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#1e2530;border-radius:8px;">
                        <tr><td style="padding:8px 9px;">
                            <div style="font-size:10px;letter-spacing:0.1em;text-transform:uppercase;color:#1e90ff;">{{ $kicker }}</div>
                            <div style="font-size:26px;font-weight:500;line-height:1.2;color:#e8ecf2;">{{ number_format($value) }}</div>
                            <div style="font-size:11px;color:#97a1b1;">{{ $meta }}</div>
                        </td></tr>
                    </table>
                </td>
            @endforeach
        </tr>
    </table>

    @if ($low->isNotEmpty())
        <div style="font-size:11px;letter-spacing:0.12em;text-transform:uppercase;color:#97a1b1;margin:0 0 8px;">Needs attention</div>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;margin:0 0 22px;">
            <tr>
                <td style="padding:6px 0;border-bottom:1px solid #363d49;font-size:11px;letter-spacing:0.08em;text-transform:uppercase;color:#97a1b1;">Item</td>
                <td align="right" style="padding:6px 0;border-bottom:1px solid #363d49;font-size:11px;letter-spacing:0.08em;text-transform:uppercase;color:#97a1b1;">In stock</td>
                <td align="right" style="padding:6px 0;border-bottom:1px solid #363d49;font-size:11px;letter-spacing:0.08em;text-transform:uppercase;color:#97a1b1;">Status</td>
            </tr>
            @foreach ($low->take(10) as $level)
                <tr>
                    <td style="padding:8px 0;border-bottom:1px solid #222a36;color:#e8ecf2;">{{ $level->item->name }}</td>
                    <td align="right" style="padding:8px 0;border-bottom:1px solid #222a36;color:#e8ecf2;">{{ $level->on_hand }}</td>
                    <td align="right" style="padding:8px 0;border-bottom:1px solid #222a36;color:{{ $level->isZero() ? '#f29b9b' : '#f0c674' }};">{{ $level->statusLabel() }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if ($notes->isNotEmpty())
        <div style="font-size:11px;letter-spacing:0.12em;text-transform:uppercase;color:#97a1b1;margin:0 0 8px;">Also worth a look</div>
        @foreach ($notes as $note)
            <div style="font-size:13px;color:#aeb7c6;margin:0 0 7px;">{{ $note }}</div>
        @endforeach
        <div style="height:17px;"></div>
    @endif

    <x-mail.button :href="route('dashboard')">Open the dashboard</x-mail.button>
</x-mail.layout>
