<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPasswordNotification extends Notification
{
    public function __construct(public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $request = request();

        return (new MailMessage)
            ->subject('Reset your StockR password')
            ->view('mail.password-reset', [
                'user' => $notifiable,
                'url' => route('password.reset', ['token' => $this->token, 'email' => $notifiable->email]),
                'minutes' => config('auth.passwords.users.expire'),
                'requestedAt' => now()->format('j M Y, H:i T'),
                'origin' => $request?->ip() ? 'IP '.$request->ip() : null,
            ]);
    }
}
