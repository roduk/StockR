<?php

namespace App\Mail;

use App\Auth\AuthMode;
use App\Enums\Role;
use App\Models\Invitation;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class InviteMail extends Mailable
{
    public function __construct(public Invitation $invitation, public string $token) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine());
    }

    public function content(): Content
    {
        return new Content(view: 'mail.invite', with: [
            'subjectLine' => $this->subjectLine(),
            'siteLabel' => $this->siteLabel(),
            'roleSummary' => match ($this->invitation->role) {
                Role::Admin => 'You can manage items, stock, locations, users, settings and alert rules, and undo movements, across the sites you are assigned to.',
                Role::Manager => "You can set up item types, custom fields, manufacturers and cable and optic lists, and check items in and out across every site you're assigned to.",
                Role::Staff => "You can check items in and out, edit items, and see stock across every site you're assigned to.",
            },
            // With directory sign-in there is no password to set: signing in accepts the invite.
            'url' => AuthMode::ldap() ? route('login') : route('invite.accept', $this->token),
            'directory' => AuthMode::ldap(),
        ]);
    }

    private function siteLabel(): string
    {
        $sites = $this->invitation->sites();

        return $this->invitation->all_sites ? 'StockR' : ($sites->count() === 1 ? $sites->first()->name : 'StockR');
    }

    private function subjectLine(): string
    {
        return str($this->invitation->actorName())->before(' ').' invited you to StockR · '.$this->siteLabel();
    }
}
