<x-mail.layout :subject="$subjectLine" :preheader="$directory ? 'Sign in with your work account by '.$invitation->expires_at->format('j F').'.' : 'Accept by '.$invitation->expires_at->format('j F').' to set your password.'" :footer="'StockR · sent to '.$invitation->email">
    <h1 style="margin:0 0 12px;font-size:22px;font-weight:500;line-height:1.25;letter-spacing:-0.015em;color:#e8ecf2;">{{ $invitation->actorName() }} added you to {{ $siteLabel }}</h1>
    <p style="margin:0 0 20px;font-size:14px;color:#aeb7c6;">{{ $roleSummary }}</p>

    <x-mail.panel :rows="[
        'Sites' => $invitation->siteNames(),
        'Role' => $invitation->role->label(),
        'Invited by' => $invitation->inviter?->email ?? $invitation->actorName(),
    ]" />

    <div style="height:24px;"></div>
    <x-mail.button :href="$url">{{ $directory ? 'Sign in to StockR' : 'Accept invite' }}</x-mail.button>
    @if ($directory)
        <p style="margin:22px 0 0;font-size:12px;color:#97a1b1;">Sign in with the same username and password you use for your computer, by {{ $invitation->expires_at->format('j F') }}. If you weren't expecting this, ignore the message: nothing is created until you sign in.</p>
    @else
        <p style="margin:22px 0 0;font-size:12px;color:#97a1b1;">The link expires on {{ $invitation->expires_at->format('j F') }}. If you weren't expecting this, ignore the message: nothing is created until you set a password.</p>
    @endif
</x-mail.layout>
