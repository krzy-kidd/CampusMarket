<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UnreadMessageReminderEmail extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $senderName,
        private readonly string $listingTitle,
        private readonly int $conversationId,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('You have an unread RECREO message')
            ->greeting('Hello '.$notifiable->first_name.',')
            ->line($this->senderName.' sent you a message about '.$this->listingTitle.'.')
            ->action('Open conversation', rtrim((string) config('campus.frontend_url'), '/').'/messages/'.$this->conversationId)
            ->line('For your privacy, the message text is not included in this email.');
    }
}
