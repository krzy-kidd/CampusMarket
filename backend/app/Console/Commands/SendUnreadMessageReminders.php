<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\UnreadMessageReminderEmail;
use App\Support\SqlFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class SendUnreadMessageReminders extends Command
{
    protected $signature = 'messages:send-unread-reminders';

    protected $description = 'Remind students about messages that remain unread';

    public function handle(): int
    {
        $now = now();
        $unreadCutoff = $now->copy()->subMinutes(30);
        $cooldownCutoff = $now->copy()->subHours(24);
        $candidates = SqlFile::select('messages/list_due_unread_reminders', [
            'buyer_unread_cutoff' => $unreadCutoff,
            'seller_unread_cutoff' => $unreadCutoff,
            'cooldown_cutoff' => $cooldownCutoff,
        ]);
        $recipientsById = User::query()
            ->whereIn('id', array_map(fn (object $candidate): int => (int) $candidate->user_id, $candidates))
            ->get()
            ->keyBy('id');
        $reminderCount = 0;

        foreach ($candidates as $candidate) {
            $senderName = trim($candidate->sender_first_name.' '.$candidate->sender_last_name);
            $message = 'You have an unread message from '.$senderName.' about '.$candidate->listing_title.'.';
            $claimed = DB::transaction(function () use ($candidate, $now, $unreadCutoff, $cooldownCutoff, $message): bool {
                if (SqlFile::execute('messages/claim_unread_reminder', [
                    'user_id' => $candidate->user_id,
                    'conversation_id' => $candidate->conversation_id,
                    'message_id' => $candidate->message_id,
                    'sent_at' => $now,
                    'checked_message_id' => $candidate->message_id,
                    'checked_conversation_id' => $candidate->conversation_id,
                    'checked_user_id' => $candidate->user_id,
                    'unread_cutoff' => $unreadCutoff,
                    'cooldown_user_id' => $candidate->user_id,
                    'cooldown_conversation_id' => $candidate->conversation_id,
                    'cooldown_cutoff' => $cooldownCutoff,
                    'blocked_conversation_id' => $candidate->conversation_id,
                ]) !== 1) {
                    return false;
                }

                SqlFile::execute('notifications/insert', [
                    'user_id' => $candidate->user_id,
                    'notification_type' => 'unread_message_reminder',
                    'message' => $message,
                    'action_url' => '/messages/'.$candidate->conversation_id,
                    'created_at' => $now,
                ]);

                return true;
            });

            if (! $claimed) {
                continue;
            }

            $recipient = $recipientsById->get((int) $candidate->user_id);
            if ($recipient?->hasVerifiedEmail() && $recipient->wantsNotification('email_unread_message_reminders')) {
                try {
                    $recipient->notify(new UnreadMessageReminderEmail(
                        $senderName,
                        $candidate->listing_title,
                        (int) $candidate->conversation_id,
                    ));
                } catch (Throwable $exception) {
                    report($exception);
                }
            }

            $reminderCount++;
        }

        $this->components->info("Created {$reminderCount} unread-message reminder(s).");

        return self::SUCCESS;
    }
}
