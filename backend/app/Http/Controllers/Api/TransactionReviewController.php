<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Support\SqlFile;
use App\Support\TransactionAccess;
use App\Support\TransactionActivity;
use App\Support\TransactionPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TransactionReviewController extends Controller
{
    public function submitReview(Request $request, Transaction $transaction): JsonResponse
    {
        $user = $request->user();
        TransactionAccess::ensureActiveAccount($user);
        TransactionAccess::ensureParticipant($transaction, $user);
        $request->merge([
            'comment' => is_string($request->input('comment'))
                ? trim($request->input('comment'))
                : $request->input('comment'),
        ]);
        $validated = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $transaction = DB::transaction(function () use ($transaction, $user, $validated): Transaction {
            $transaction = Transaction::query()
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($transaction->buyer_id === $user->id || $transaction->seller_id === $user->id, 404, 'This transaction was not found.');
            abort_unless($transaction->transaction_status === 'completed', 409, 'Reviews can only be submitted after a transaction is completed.');
            abort_if(
                $transaction->reviews()->where('reviewer_id', $user->id)->exists(),
                409,
                'You have already reviewed this transaction.',
            );

            $reviewedUserId = $user->id === $transaction->buyer_id
                ? $transaction->seller_id
                : $transaction->buyer_id;
            $transaction->reviews()->create([
                'reviewer_id' => $user->id,
                'reviewed_user_id' => $reviewedUserId,
                'rating' => $validated['rating'],
                'comment' => ($validated['comment'] ?? '') !== '' ? $validated['comment'] : null,
                'created_at' => now(),
            ]);
            SqlFile::execute('notifications/insert', [
                'user_id' => $reviewedUserId,
                'notification_type' => 'new_review',
                'message' => 'You received a new rating for '.$transaction->listing()->value('title').'.',
                'action_url' => '/transactions/'.$transaction->id,
                'created_at' => now(),
            ]);
            TransactionActivity::emailParticipantAfterCommit($reviewedUserId, 'You received a new review.');

            return $transaction->fresh([
                'listing:id,title,listing_status,quantity_available',
                'buyer:id,first_name,last_name,profile_photo_path',
                'seller:id,first_name,last_name,profile_photo_path',
                'events.actor:id,first_name,last_name',
                'reports',
                'reviews' => fn ($query) => $query
                    ->where(fn ($reviewQuery) => $reviewQuery
                        ->where('moderation_status', 'visible')
                        ->orWhere('reviewer_id', $user->id))
                    ->with('reviewer:id,first_name,last_name'),
            ]);
        });

        return response()->json(['transaction' => TransactionPresenter::present($transaction, $user->id)], 201);
    }
}
