<?php

namespace App\Console\Commands;

use App\Models\PlatformSetting;
use App\Models\Transaction;
use App\Models\TransactionEvent;
use App\Models\User;
use App\Notifications\TransactionUpdateEmail;
use App\Support\SqlFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ExpireUnansweredCancellationRequests extends Command
{
    protected $signature = 'transactions:expire-unanswered-cancellations';

    protected $description = 'Cancel transactions when the other participant does not answer a cancellation request in time';

    public function handle(): int
    {
        $expiredCount = 0;
        $deadline = now()->subHours(PlatformSetting::cancellationResponseHours());

        Transaction::query()
            ->whereIn('transaction_status', ['pending_agreement', 'meetup_arranged'])
            ->whereNotNull('cancellation_requested_at')
            ->where('cancellation_requested_at', '<=', $deadline)
            ->orderBy('id')
            ->chunkById(100, function ($transactions) use (&$expiredCount, $deadline): void {
                foreach ($transactions as $candidate) {
                    $expired = DB::transaction(function () use ($candidate, $deadline): bool {
                        $transaction = Transaction::query()
                            ->whereKey($candidate->id)
                            ->lockForUpdate()
                            ->firstOrFail();
                        if (
                            ! in_array($transaction->transaction_status, ['pending_agreement', 'meetup_arranged'], true)
                            || $transaction->cancellation_requested_at === null
                            || $transaction->cancellation_requested_at->greaterThan($deadline)
                        ) {
                            return false;
                        }

                        SqlFile::execute('transactions/cancel', [
                            'transaction_id' => $transaction->id,
                            'cancelled_at' => now(),
                            'cancellation_reason' => 'The cancellation request was not answered before the response deadline.',
                            'preserve_cancellation_requested_at' => false,
                        ]);
                        SqlFile::execute('transactions/release_listing', ['listing_id' => $transaction->listing_id]);
                        TransactionEvent::query()->create([
                            'transaction_id' => $transaction->id,
                            'actor_id' => null,
                            'event_type' => 'cancellation_request_expired',
                            'event_description' => 'The cancellation request was not answered before the deadline. The transaction was cancelled and the listing released.',
                            'created_at' => now(),
                        ]);
                        foreach ([$transaction->buyer_id, $transaction->seller_id] as $userId) {
                            SqlFile::execute('notifications/insert', [
                                'user_id' => $userId,
                                'notification_type' => 'transaction_update',
                                'message' => 'The cancellation request was not answered before the deadline. The transaction was cancelled and the listing released.',
                                'action_url' => '/transactions/'.$transaction->id,
                                'created_at' => now(),
                            ]);
                        }

                        return true;
                    });

                    if ($expired) {
                        $expiredCount++;
                        foreach ([$candidate->buyer_id, $candidate->seller_id] as $userId) {
                            try {
                                User::query()->find($userId)?->notify(new TransactionUpdateEmail('A cancellation request expired and the transaction was cancelled.'));
                            } catch (Throwable $exception) {
                                report($exception);
                            }
                        }
                    }
                }
            });

        $this->components->info("Expired {$expiredCount} cancellation request(s).");

        return self::SUCCESS;
    }
}
