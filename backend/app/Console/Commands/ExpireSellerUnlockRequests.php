<?php

namespace App\Console\Commands;

use App\Models\Listing;
use App\Models\Transaction;
use App\Models\TransactionEvent;
use App\Models\User;
use App\Notifications\TransactionUpdateEmail;
use App\Support\SqlFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ExpireSellerUnlockRequests extends Command
{
    protected $signature = 'transactions:expire-unanswered-unlocks';

    protected $description = 'Release listings when buyers do not respond to seller unlock requests in time';

    public function handle(): int
    {
        $expiredCount = 0;

        Transaction::query()
            ->where('transaction_status', 'meetup_arranged')
            ->whereNotNull('seller_unlock_requested_at')
            ->whereNotNull('buyer_unlock_response_deadline')
            ->where('buyer_unlock_response_deadline', '<=', now())
            ->orderBy('id')
            ->chunkById(100, function ($transactions) use (&$expiredCount): void {
                foreach ($transactions as $candidate) {
                    $expired = DB::transaction(function () use ($candidate): bool {
                        $transaction = Transaction::query()
                            ->whereKey($candidate->id)
                            ->lockForUpdate()
                            ->firstOrFail();
                        if (
                            $transaction->transaction_status !== 'meetup_arranged'
                            || $transaction->seller_unlock_requested_at === null
                            || $transaction->buyer_unlock_response_deadline === null
                            || $transaction->buyer_unlock_response_deadline->isFuture()
                        ) {
                            return false;
                        }

                        $listing = Listing::query()
                            ->whereKey($transaction->listing_id)
                            ->lockForUpdate()
                            ->firstOrFail();
                        SqlFile::execute('transactions/cancel', [
                            'transaction_id' => $transaction->id,
                            'cancelled_at' => now(),
                            'cancellation_reason' => 'The buyer did not respond to the seller unlock request before the response deadline.',
                            'preserve_cancellation_requested_at' => false,
                        ]);
                        SqlFile::execute('transactions/release_listing', ['listing_id' => $listing->id]);
                        TransactionEvent::query()->create([
                            'transaction_id' => $transaction->id,
                            'actor_id' => null,
                            'event_type' => 'seller_unlock_expired',
                            'event_description' => 'The buyer did not respond before the deadline. The transaction was cancelled and the listing released.',
                            'created_at' => now(),
                        ]);
                        foreach ([$transaction->buyer_id, $transaction->seller_id] as $userId) {
                            SqlFile::execute('notifications/insert', [
                                'user_id' => $userId,
                                'notification_type' => 'transaction_update',
                                'message' => 'The buyer did not respond before the deadline. The transaction was cancelled and the listing released.',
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
                                User::query()->find($userId)?->notify(new TransactionUpdateEmail('A seller unlock request expired and the transaction was cancelled.'));
                            } catch (Throwable $exception) {
                                report($exception);
                            }
                        }
                    }
                }
            });

        $this->components->info("Expired {$expiredCount} seller unlock request(s).");

        return self::SUCCESS;
    }
}
