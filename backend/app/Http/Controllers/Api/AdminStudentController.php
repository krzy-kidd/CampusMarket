<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdminNotice;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\Message;
use App\Models\Report;
use App\Models\Review;
use App\Models\Transaction;
use App\Models\TransactionEvent;
use App\Models\User;
use App\Models\Verification;
use App\Models\VerificationAttempt;
use App\Support\AdminAuditLogger;
use App\Support\AdminNotifier;
use App\Support\SqlFile;
use App\Support\TransactionActivity;
use App\Support\UserRiskAssessor;
use App\Support\UserSessions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;
use Throwable;

class AdminStudentController extends Controller
{
    public function students(Request $request): JsonResponse
    {
        $students = User::query()
            ->whereDoesntHave('admin')
            ->when($request->filled('search'), function (Builder $query) use ($request): void {
                $search = trim((string) $request->query('search'));
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('email', 'like', '%'.$search.'%')
                        ->orWhere('first_name', 'like', '%'.$search.'%')
                        ->orWhere('last_name', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate(20, ['id', 'first_name', 'last_name', 'email', 'account_status', 'email_verified_at', 'created_at', 'profile_photo_path']);

        $risks = UserRiskAssessor::assessMany($students->getCollection());
        $students->getCollection()->each(function (User $student) use ($risks): void {
            $student->setAttribute('profile_photo_url', $student->profilePhotoUrl());
            $student->setAttribute('risk', $risks[(int) $student->id] ?? null);
        });

        return response()->json($students);
    }

    public function updateStudent(Request $request, User $user): JsonResponse
    {
        abort_if($user->admin()->exists(), 409, 'Admin accounts cannot be changed through student management.');
        $validated = $request->validate([
            'account_status' => ['required', Rule::in(['active', 'restricted', 'suspended', 'deactivated'])],
        ]);

        [$user, $cancelledTransactions, $reviewTransactions, $createdDisputeForReview] = DB::transaction(function () use ($request, $user, $validated): array {
            $user = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_if($user->admin()->exists(), 409, 'Admin accounts cannot be changed through student management.');
            $user->forceFill($validated)->save();

            $cancelledTransactions = 0;
            $reviewTransactions = 0;
            $createdDisputeForReview = false;
            if ($validated['account_status'] !== 'active') {
                $transactions = Transaction::query()
                    ->where(fn (Builder $query) => $query
                        ->where('buyer_id', $user->id)
                        ->orWhere('seller_id', $user->id))
                    ->whereIn('transaction_status', Transaction::ACTIVE_STATUSES)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
                $listingTitles = Listing::query()
                    ->whereIn('id', $transactions->pluck('listing_id')->unique()->all())
                    ->pluck('title', 'id');

                foreach ($transactions as $transaction) {
                    if ($transaction->transaction_status === 'disputed') {
                        $reviewTransactions++;

                        continue;
                    }

                    $handoffOrPaymentStarted = $transaction->buyer_payment_confirmed_at !== null
                        || $transaction->seller_payment_confirmed_at !== null
                        || $transaction->buyer_completion_confirmed_at !== null
                        || $transaction->seller_completion_confirmed_at !== null;
                    if ($handoffOrPaymentStarted) {
                        $description = 'An administrator changed a participant account status to '.$validated['account_status'].' after payment or handoff had been confirmed. The transaction is paused for administrator review.';
                        SqlFile::execute('reports/insert_transaction_dispute', [
                            'reporter_id' => $request->user()->id,
                            'reported_user_id' => $user->id,
                            'listing_id' => $transaction->listing_id,
                            'transaction_id' => $transaction->id,
                            'reason' => 'Other',
                            'description' => $description,
                            'evidence_path' => null,
                        ]);
                        SqlFile::execute('transactions/dispute', [
                            'transaction_id' => $transaction->id,
                            'disputed_at' => now(),
                        ]);
                        $transaction->refresh();
                        TransactionEvent::query()->create([
                            'transaction_id' => $transaction->id,
                            'actor_id' => $request->user()->id,
                            'event_type' => 'account_status_dispute_review_required',
                            'event_description' => $description,
                            'created_at' => now(),
                        ]);

                        $createdDisputeForReview = true;
                        $reviewTransactions++;
                        $listingTitle = $listingTitles[$transaction->listing_id] ?? '';
                        foreach (array_unique([$transaction->buyer_id, $transaction->seller_id]) as $participantId) {
                            SqlFile::execute('notifications/insert', [
                                'user_id' => $participantId,
                                'notification_type' => 'transaction_update',
                                'message' => 'Transaction update for '.$listingTitle.': '.$description,
                                'action_url' => '/transactions/'.$transaction->id,
                                'created_at' => now(),
                            ]);

                            TransactionActivity::emailParticipantAfterCommit(
                                (int) $participantId,
                                'A RECREO administrator paused a transaction for review after an account status changed. Sign in to view the transaction history.',
                            );
                        }

                        continue;
                    }

                    $description = 'The transaction was cancelled because a participant account was '.$validated['account_status'].'. The listing was released if its seller remains active.';
                    SqlFile::execute('transactions/cancel', [
                        'transaction_id' => $transaction->id,
                        'cancelled_at' => now(),
                        'cancellation_reason' => $description,
                        'preserve_cancellation_requested_at' => false,
                    ]);
                    SqlFile::execute('transactions/release_listing', ['listing_id' => $transaction->listing_id]);
                    $transaction->refresh();
                    TransactionEvent::query()->create([
                        'transaction_id' => $transaction->id,
                        'actor_id' => $request->user()->id,
                        'event_type' => 'account_status_transaction_cancelled',
                        'event_description' => $description,
                        'created_at' => now(),
                    ]);

                    $listingTitle = $listingTitles[$transaction->listing_id] ?? '';
                    foreach (array_unique([$transaction->buyer_id, $transaction->seller_id]) as $participantId) {
                        SqlFile::execute('notifications/insert', [
                            'user_id' => $participantId,
                            'notification_type' => 'transaction_update',
                            'message' => 'Transaction update for '.$listingTitle.': '.$description,
                            'action_url' => '/transactions/'.$transaction->id,
                            'created_at' => now(),
                        ]);

                        TransactionActivity::emailParticipantAfterCommit(
                            (int) $participantId,
                            'A RECREO administrator cancelled a transaction after changing a participant account status. Sign in to view the transaction history.',
                        );
                    }

                    $cancelledTransactions++;
                }

                UserSessions::endAll($user);
                $user->tokens()->delete();
            }

            AdminAuditLogger::record($request, 'student_status_updated', 'user', $user->id);

            return [$user, $cancelledTransactions, $reviewTransactions, $createdDisputeForReview];
        });

        if ($createdDisputeForReview) {
            AdminNotifier::send('A transaction involving a non-active student account needs administrator review.', 'email_admin_student_account_alerts');
        }

        return response()->json([
            'student' => $user->only(['id', 'first_name', 'last_name', 'email', 'account_status']),
            'cancelled_transactions_count' => $cancelledTransactions,
            'transactions_requiring_admin_review_count' => $reviewTransactions,
        ]);
    }

    public function destroyStudent(Request $request, User $user): JsonResponse
    {
        abort_if($user->admin()->exists(), 409, 'Admin accounts cannot be deleted through student management.');
        abort_unless($user->account_status === 'deactivated', 409, 'Only deactivated student accounts can be deleted.');

        $paths = DB::transaction(function () use ($request, $user): array {
            $user = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_if($user->admin()->exists(), 409, 'Admin accounts cannot be deleted through student management.');
            abort_unless($user->account_status === 'deactivated', 409, 'Only deactivated student accounts can be deleted.');
            abort_if(
                Transaction::query()
                    ->where(fn (Builder $query) => $query
                        ->where('buyer_id', $user->id)
                        ->orWhere('seller_id', $user->id))
                    ->whereIn('transaction_status', Transaction::ACTIVE_STATUSES)
                    ->exists(),
                409,
                'Resolve or cancel all active and disputed transactions before deleting this account.',
            );

            $listingIds = Listing::query()->where('seller_id', $user->id)->pluck('id');
            $transactionIds = Transaction::query()
                ->where(fn (Builder $query) => $query
                    ->where('buyer_id', $user->id)
                    ->orWhere('seller_id', $user->id))
                ->pluck('id');
            $conversationIds = Conversation::query()
                ->where(fn (Builder $query) => $query
                    ->where('buyer_id', $user->id)
                    ->orWhere('seller_id', $user->id))
                ->orWhereHas('messages', fn (Builder $query) => $query->where('sender_id', $user->id))
                ->pluck('id');
            $verificationIds = Verification::query()->where('user_id', $user->id)->pluck('id');
            $attemptIds = VerificationAttempt::query()
                ->where('user_id', $user->id)
                ->orWhereIn('verification_id', $verificationIds)
                ->pluck('id');

            $paths = [
                'images' => array_values(array_unique(
                    ListingImage::query()->whereIn('listing_id', $listingIds)->pluck('image_url')->all(),
                )),
                'profile_photo' => array_values(array_filter([$user->profile_photo_path])),
                'report_evidence' => array_values(array_unique(array_filter(
                    Report::query()
                        ->where(fn (Builder $query) => $query
                            ->where('reporter_id', $user->id)
                            ->orWhere('reported_user_id', $user->id)
                            ->orWhereIn('listing_id', $listingIds)
                            ->orWhereIn('transaction_id', $transactionIds))
                        ->pluck('evidence_path')
                        ->all(),
                ))),
                'cor' => array_values(array_unique(array_filter(array_merge(
                    Verification::query()->whereIn('id', $verificationIds)->pluck('cor_file_path')->all(),
                    VerificationAttempt::query()->whereIn('id', $attemptIds)->pluck('cor_file_path')->all(),
                )))),
            ];

            Report::query()
                ->where(fn (Builder $query) => $query
                    ->where('reporter_id', $user->id)
                    ->orWhere('reported_user_id', $user->id)
                    ->orWhereIn('listing_id', $listingIds)
                    ->orWhereIn('transaction_id', $transactionIds))
                ->delete();
            DB::table('review_moderation_history')
                ->whereIn('review_id', Review::query()
                    ->where(fn (Builder $query) => $query
                        ->where('reviewer_id', $user->id)
                        ->orWhere('reviewed_user_id', $user->id)
                        ->orWhereIn('transaction_id', $transactionIds))
                    ->select('id'))
                ->delete();
            Review::query()
                ->where(fn (Builder $query) => $query
                    ->where('reviewer_id', $user->id)
                    ->orWhere('reviewed_user_id', $user->id)
                    ->orWhereIn('transaction_id', $transactionIds))
                ->delete();
            TransactionEvent::query()
                ->where(fn (Builder $query) => $query
                    ->where('actor_id', $user->id)
                    ->orWhereIn('transaction_id', $transactionIds))
                ->delete();
            Message::query()
                ->where('sender_id', $user->id)
                ->orWhereIn('conversation_id', $conversationIds)
                ->delete();
            Conversation::query()
                ->whereIn('id', $conversationIds)
                ->orWhereIn('transaction_id', $transactionIds)
                ->delete();
            Transaction::query()->whereIn('id', $transactionIds)->delete();
            DB::table('listing_moderation_history')->whereIn('listing_id', $listingIds)->delete();
            Listing::query()->whereIn('id', $listingIds)->delete();
            SqlFile::execute('notifications/delete_for_user', ['user_id' => $user->id]);
            AdminNotice::query()
                ->where(fn (Builder $query) => $query
                    ->where('recipient_id', $user->id)
                    ->orWhere('sender_id', $user->id))
                ->delete();

            Verification::query()
                ->where('reviewed_by', $user->id)
                ->update(['reviewed_by' => null]);
            VerificationAttempt::query()
                ->where('reviewed_by', $user->id)
                ->update(['reviewed_by' => null]);
            Verification::query()
                ->where(fn (Builder $query) => $query
                    ->whereIn('id', $verificationIds)
                    ->orWhereIn('current_attempt_id', $attemptIds))
                ->update(['current_attempt_id' => null]);
            VerificationAttempt::query()->whereIn('id', $attemptIds)->delete();
            Verification::query()->whereIn('id', $verificationIds)->delete();

            UserSessions::endAll($user);
            $user->tokens()->delete();

            AdminAuditLogger::record($request, 'student_deleted', 'user', $user->id);
            $user->delete();

            return $paths;
        });

        $imageCleanupSucceeded = true;
        $profilePhotoCleanupSucceeded = true;
        $reportEvidenceCleanupSucceeded = true;
        $corCleanupSucceeded = true;
        try {
            if ($paths['images'] !== []) {
                $imageCleanupSucceeded = Storage::disk((string) config('campus.listing_image_disk', 'public'))
                    ->delete($paths['images']);
            }
        } catch (Throwable $exception) {
            report($exception);
            $imageCleanupSucceeded = false;
        }
        try {
            if ($paths['profile_photo'] !== []) {
                $profilePhotoCleanupSucceeded = Storage::disk((string) config('campus.listing_image_disk', 'public'))
                    ->delete($paths['profile_photo']);
            }
        } catch (Throwable $exception) {
            report($exception);
            $profilePhotoCleanupSucceeded = false;
        }
        try {
            if ($paths['report_evidence'] !== []) {
                $reportEvidenceCleanupSucceeded = Storage::disk('local')->delete($paths['report_evidence']);
            }
        } catch (Throwable $exception) {
            report($exception);
            $reportEvidenceCleanupSucceeded = false;
        }
        try {
            if ($paths['cor'] !== []) {
                $corCleanupSucceeded = Storage::disk('local')->delete($paths['cor']);
            }
        } catch (Throwable $exception) {
            report($exception);
            $corCleanupSucceeded = false;
        }
        $cleanupWarning = null;
        if (! $imageCleanupSucceeded || ! $profilePhotoCleanupSucceeded || ! $reportEvidenceCleanupSucceeded || ! $corCleanupSucceeded) {
            report(new RuntimeException('Some files for a deleted student account could not be removed.'));
            $cleanupWarning = 'The account was deleted, but some stored files could not be removed.';
        }

        return response()->json([
            'message' => 'Deactivated student account and related data deleted.',
            'warning' => $cleanupWarning,
        ]);
    }
}
