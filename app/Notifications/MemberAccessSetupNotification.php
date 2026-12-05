<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MemberAccessSetupNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $setupUrl,
        private readonly string $tenantName,
        private readonly string $tenantCode,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Set up your {$this->tenantName} member account")
            ->greeting("Hello {$notifiable->name},")
            ->line("Your online member account for {$this->tenantName} has been created.")
            ->line("Your SACCO organization code is {$this->tenantCode}.")
            ->line('Use the secure link below to create your six-digit member PIN. This link can only be used once and expires in 48 hours.')
            ->action('Set up my PIN', $this->setupUrl)
            ->line('SACCO staff will never ask you to share your PIN or one-time verification codes.');
    }
}
