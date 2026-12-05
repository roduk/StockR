<x-mail.layout :subject="$subjectLine" :brand="false" :preheader="'None left at '.$level->site->name.'.'"
               :footer="'Sent because you follow stock alerts for '.$level->site->name.'. Turn them off on your account page.'">
    <div style="margin:0 0 22px;">
        <span style="display:inline-block;padding:3px 10px;border-radius:6px;background:#44262a;color:#f29b9b;font-size:11px;">Out of stock</span>
        <span style="font-size:12px;color:#97a1b1;">&nbsp; {{ $level->site->name }} · {{ $level->path() }}</span>
    </div>

    <h1 style="margin:0 0 5px;font-size:20px;font-weight:500;line-height:1.25;color:#e8ecf2;">{{ $level->item->name }}</h1>
    <div style="font-size:13px;color:#97a1b1;margin:0 0 22px;">{{ collect([$level->item->sku, $level->item->type?->name])->filter()->join(' · ') }}</div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;margin:0 0 22px;">
        @foreach ([
            'In stock' => '0',
            'Low stock at' => $level->low_stock_at,
            'Last taken' => $last ? abs($last->quantity).' by '.$last->actorShortName().' · '.$last->created_at->format('j M H:i') : 'not recorded',
        ] as $label => $value)
            <tr>
                <td style="padding:8px 0;border-bottom:1px solid #222a36;color:#97a1b1;">{{ $label }}</td>
                <td align="right" style="padding:8px 0;border-bottom:1px solid #222a36;color:#e8ecf2;">{{ $value }}</td>
            </tr>
        @endforeach
    </table>

    <x-mail.button :href="route('items.show', $level->item)">Open item</x-mail.button>

    @if ($elsewhere)
        <p style="margin:22px 0 0;font-size:12px;color:#97a1b1;">{{ $elsewhere->site->name }} has {{ $elsewhere->on_hand }} in stock.</p>
    @endif
</x-mail.layout>
