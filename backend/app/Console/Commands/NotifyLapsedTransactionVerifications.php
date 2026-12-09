<?php

namespace App\Console\Commands;

use App\Models\AcademicYear;
use App\Models\Notification;
use App\Models\Transaction;
use App\Models\Verification;
use App\Support\SqlFile;
use App\Support\TransactionActivity;
use Illuminate\Console\Command;

class NotifyLapsedTransactionVerifications extends Command
{
    protected $signature = 'transactions:notify-lapsed-verifications';

    protected $description = 'Notify both participants when one party is no longer verified during an active transaction';

    public function handle(): int
    {
        $academicYear = AcademicYear::current();

        if ($academicYear === null) {
            $this->components->info('No current academic year is configured; nothing to check.');

            return self::SUCCESS;
        }

        $createdCount = 0;
        $verifiedUserIds = Verification::query()
            ->where('academic_year_id', $academicYear->id)
            ->where('submission_status', 'approved')
            ->pluck('user_id')
            ->flip();

        Transaction::query()
            ->whereIn('transaction_status', Transaction::ACTIVE_STATUSES)
            ->with(['buyer', 'seller'])
            ->chunkById(100, function ($transactions) use ($academicYear, $verifiedUserIds, &$createdCount): void {
                foreach ($transactions as $transaction) {
                    foreach ([$transaction->buyer, $transaction->seller] as $participant) {
                        if ($participant === null
                            || $participant->account_status !== 'active'
                            || ($participant->hasVerifiedEmail() && isset($verifiedUserIds[$participant->id]))) {
                            continue;
                        }

                        $counterpart = $participant->id === $transaction->buyer_id
                            ? $transaction->seller
                            : $transaction->buyer;
                        $participantName = trim($participant->first_name.' '.$participant->last_name);

                        $createdCount += $this->notify(
                            $transaction,
                            $participant->id,
                            'Your WMSU verification is no longer current for academic year '.$academicYear->academic_year
                                .'. You can finish transaction #'.$transaction->id
                                .', but new listings, messages, and purchases are locked until you are verified again.',
                        );

                        if ($counterpart !== null) {
                            $createdCount += $this->notify(
                                $transaction,
                                $counterpart->id,
                                $participantName.' is no longer verified for the current academic year.'
                                    .' You can still finish transaction #'.$transaction->id
                                    .' together; new dealings with this account are locked until re-verification.',
                            );
                        }
                    }
                }
            });

        $this->components->info("Created {$createdCount} verification-lapse notification(s).");

        return self::SUCCESS;
    }

    private function notify(Transaction $transaction, int $userId, string $message): int
    {
        $actionUrl = '/transactions/'.$transaction->id;

        $alreadyNotified = Notification::query()
            ->where('user_id', $userId)
            ->where('notification_type', 'transaction_verification_lapsed')
            ->where('action_url', $actionUrl)
            ->where('message', $message)
            ->exists();

        if ($alreadyNotified) {
            return 0;
        }

        SqlFile::execute('notifications/insert', [
            'user_id' => $userId,
            'notification_type' => 'transaction_verification_lapsed',
            'message' => $message,
            'action_url' => $actionUrl,
            'created_at' => now(),
        ]);

        TransactionActivity::emailParticipantAfterCommit($userId, $message);

        return 1;
    }
}
