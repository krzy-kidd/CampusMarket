<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TransactionUpdateEmail extends Notification
{
    use Queueable;

    public function __construct(private readonly string $summary) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('RECREO transaction update')
            ->greeting('Hello '.$notifiable->first_name.',')
            ->line($this->summary)
            ->line('Sign in to RECREO to view the transaction and its latest details.');
    }
}
