<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PrivilegedLoginCodeNotification extends Notification
{
    use Queueable;

    public function __construct(public readonly string $code) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your SACCO staff sign-in verification code')
            ->greeting("Hello {$notifiable->name},")
            ->line("Your staff sign-in verification code is {$this->code}.")
            ->line('It expires in 5 minutes and can only be used once. If you did not try to sign in, ignore this email and contact your SACCO.')
            ->line('Never share this code with anyone.');
    }
}
