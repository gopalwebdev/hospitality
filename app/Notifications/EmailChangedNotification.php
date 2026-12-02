<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the old address that the account now signs in somewhere else.
 *
 * Only the product team change an account's email. This goes to the address
 * that is no longer the account's, so someone whose email was changed without
 * them knowing hears about it.
 */
class EmailChangedNotification extends Notification
{
    public function __construct(
        private readonly string $newEmail,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your sign-in email was changed')
            ->greeting('Your sign-in email was changed')
            ->line("Your account now signs in with {$this->newEmail}. Sign-in codes will go there from now on.")
            ->line('If you did not ask for this, contact whoever runs your account straight away.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'new_email' => $this->newEmail,
        ];
    }
}
