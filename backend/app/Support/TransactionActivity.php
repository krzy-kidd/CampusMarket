<?php

namespace App\Support;

use App\Models\Transaction;
use App\Models\TransactionEvent;
use App\Models\User;
use App\Notifications\TransactionUpdateEmail;
use Illuminate\Support\Facades\DB;
use Throwable;

final class TransactionActivity
{
    public static function recordEvent(Transaction $transaction, User $actor, string $type, string $description): void
    {
        TransactionEvent::query()->create([
            'transaction_id' => $transaction->id,
            'actor_id' => $actor->id,
            'event_type' => $type,
            'event_description' => $description,
            'created_at' => now(),
        ]);
        $listingTitle = $transaction->relationLoaded('listing')
            ? $transaction->listing?->title
            : $transaction->listing()->value('title');
        self::notifyParticipants(
            $transaction,
            'Transaction update for '.$listingTitle.': '.$description,
            $actor->id,
        );
    }

    public static function notifyParticipants(Transaction $transaction, string $message, ?int $excludeUserId = null): void
    {
        foreach ([$transaction->buyer_id, $transaction->seller_id] as $userId) {
            if ($userId === $excludeUserId) {
                continue;
            }

            SqlFile::execute('notifications/insert', [
                'user_id' => $userId,
                'notification_type' => 'transaction_update',
                'message' => $message,
                'action_url' => '/transactions/'.$transaction->id,
                'created_at' => now(),
            ]);

            self::emailParticipantAfterCommit($userId, 'There is a new update on your RECREO transaction.');
        }
    }

    public static function emailParticipantAfterCommit(int $userId, string $summary): void
    {
        DB::afterCommit(function () use ($userId, $summary): void {
            $send = static function () use ($userId, $summary): void {
                $user = User::query()->find($userId);
                if ($user === null || ! $user->wantsNotification('email_transaction_updates')) {
                    return;
                }

                try {
                    $user->notify(new TransactionUpdateEmail($summary));
                } catch (Throwable $exception) {
                    report($exception);
                }
            };

            if (app()->runningUnitTests()) {
                $send();

                return;
            }

            defer($send);
        });
    }

    public static function recordConversationMessage(Transaction $transaction, User $sender, string $message): void
    {
        $conversation = $transaction->conversation()->firstOrFail();
        $conversation->messages()->create([
            'sender_id' => $sender->id,
            'message_text' => $message,
            'sent_at' => now(),
        ]);
        $conversation->touch();
    }
}
