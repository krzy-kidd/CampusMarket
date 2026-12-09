<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AdminNoticeEmail extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $noticeSubject,
        private readonly string $noticeBody,
        private readonly string $senderName,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('RECREO admin notice: '.$this->noticeSubject)
            ->greeting('Hello '.$notifiable->first_name.',')
            ->line($this->senderName.' sent you a notice as a RECREO administrator.')
            ->line('Subject: '.$this->noticeSubject)
            ->line($this->noticeBody)
            ->line('Sign in to RECREO to view this notice with your other notifications.');
    }
}
