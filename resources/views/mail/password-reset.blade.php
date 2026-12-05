<x-mail.layout subject="Reset your StockR password" :preheader="'This link works for '.$minutes.' minutes.'" :footer="'StockR · sent to '.$user->email">
    <h1 style="margin:0 0 12px;font-size:22px;font-weight:500;line-height:1.25;letter-spacing:-0.015em;color:#e8ecf2;">Reset your password</h1>
    <p style="margin:0 0 20px;font-size:14px;color:#aeb7c6;">Someone asked to reset the password for {{ $user->email }}. The link below is good for {{ $minutes }} minutes and can be used once.</p>

    <x-mail.button :href="$url">Choose a new password</x-mail.button>

    <div style="height:24px;"></div>
    <x-mail.panel :rows="array_filter([
        'Requested' => $requestedAt,
        'From' => $origin,
    ])" />

    <p style="margin:22px 0 0;font-size:12px;color:#97a1b1;">Didn't request this? Your password hasn't changed. Tell an admin if you keep getting these.</p>
</x-mail.layout>
