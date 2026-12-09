<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Models\Transaction;
use App\Models\TransactionEvent;
use App\Support\SqlFile;
use App\Support\TransactionAccess;
use App\Support\TransactionActivity;
use App\Support\TransactionPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TransactionCancellationController extends Controller
{
    public function requestUnlock(Request $request, Transaction $transaction): JsonResponse
    {
        $user = $request->user();
        TransactionAccess::ensureActiveAccount($user);
        TransactionAccess::ensureParticipant($transaction, $user);
        abort_unless($transaction->seller_id === $user->id, 403, 'Only the seller can request to release this listing.');

        $transaction = DB::transaction(function () use ($transaction, $user): Transaction {
            $transaction = Transaction::query()
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($transaction->seller_id === $user->id, 403, 'Only the seller can request to release this listing.');
            abort_unless($transaction->transaction_status === 'meetup_arranged', 409, 'A listing can only be released after a meetup is arranged.');
            abort_if($transaction->seller_unlock_requested_at !== null, 409, 'An unlock request is already active for this transaction.');
            abort_if($transaction->cancellation_requested_at !== null, 409, 'A cancellation request is awaiting a response.');
            abort_if(
                $transaction->buyer_completion_confirmed_at !== null
                    || $transaction->seller_completion_confirmed_at !== null
                    || $transaction->buyer_payment_confirmed_at !== null
                    || $transaction->seller_payment_confirmed_at !== null,
                409,
                'Payment or handoff has already been confirmed. Report a problem instead of releasing the listing.',
            );

            $responseHours = PlatformSetting::sellerUnlockResponseHours();
            abort_if($responseHours < 1, 500, 'The seller unlock response window is not configured.');

            $requestedAt = now();
            $deadline = $requestedAt->copy()->addHours($responseHours);
            $transaction->update([
                'seller_unlock_requested_at' => $requestedAt,
                'buyer_unlock_response_deadline' => $deadline,
            ]);
            TransactionActivity::recordEvent(
                $transaction,
                $user,
                'seller_unlock_requested',
                'The seller requested to release the listing. The buyer has until '.$deadline->toDayDateTimeString().' to respond.',
            );
            TransactionActivity::recordConversationMessage(
                $transaction,
                $user,
                'The seller requested to release the listing. Please respond by '.$deadline->toDayDateTimeString().'.',
            );

            return $transaction->fresh([
                'listing:id,title,listing_status,quantity_available',
                'buyer:id,first_name,last_name,profile_photo_path',
                'seller:id,first_name,last_name,profile_photo_path',
                'events.actor:id,first_name,last_name',
                'reports',
            ]);
        });
        if ($transaction->transaction_status === 'cancelled') {
            Cache::forget(ListingController::POPULAR_CATEGORIES_CACHE_KEY);
        }

        return response()->json(['transaction' => TransactionPresenter::present($transaction, $user->id)]);
    }

    public function respondToUnlock(Request $request, Transaction $transaction): JsonResponse
    {
        $user = $request->user();
        TransactionAccess::ensureActiveAccount($user);
        TransactionAccess::ensureParticipant($transaction, $user);
        abort_unless($transaction->buyer_id === $user->id, 403, 'Only the buyer can respond to a seller unlock request.');
        $validated = $request->validate([
            'decision' => ['required', 'in:accept,decline'],
        ]);

        $transaction = DB::transaction(function () use ($transaction, $user, $validated): Transaction {
            $transaction = Transaction::query()
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($transaction->buyer_id === $user->id, 403, 'Only the buyer can respond to a seller unlock request.');
            abort_unless($transaction->transaction_status === 'meetup_arranged', 409, 'This transaction is no longer awaiting an unlock response.');
            abort_if($transaction->cancellation_requested_at !== null, 409, 'A cancellation request is awaiting a response.');
            abort_if(
                $transaction->buyer_completion_confirmed_at !== null
                    || $transaction->seller_completion_confirmed_at !== null
                    || $transaction->buyer_payment_confirmed_at !== null
                    || $transaction->seller_payment_confirmed_at !== null,
                409,
                'Payment or handoff has already been confirmed. Report a problem instead of releasing the listing.',
            );
            abort_unless(
                $transaction->seller_unlock_requested_at !== null && $transaction->buyer_unlock_response_deadline !== null,
                409,
                'There is no active seller unlock request.',
            );
            if (now()->greaterThanOrEqualTo($transaction->buyer_unlock_response_deadline)) {
                SqlFile::execute('transactions/cancel', [
                    'transaction_id' => $transaction->id,
                    'cancelled_at' => now(),
                    'cancellation_reason' => 'The buyer did not respond to the seller unlock request before the response deadline.',
                    'preserve_cancellation_requested_at' => false,
                ]);
                SqlFile::execute('transactions/release_listing', ['listing_id' => $transaction->listing_id]);
                $transaction->refresh();
                TransactionEvent::query()->create([
                    'transaction_id' => $transaction->id,
                    'actor_id' => null,
                    'event_type' => 'seller_unlock_expired',
                    'event_description' => 'The buyer did not respond before the deadline. The transaction was cancelled and the listing released.',
                    'created_at' => now(),
                ]);
                TransactionActivity::notifyParticipants(
                    $transaction,
                    'The buyer did not respond before the deadline. The transaction was cancelled and the listing released.',
                );
            } elseif ($validated['decision'] === 'accept') {
                SqlFile::execute('transactions/cancel', [
                    'transaction_id' => $transaction->id,
                    'cancelled_at' => now(),
                    'cancellation_reason' => 'The buyer accepted the seller’s request to release the listing.',
                    'preserve_cancellation_requested_at' => false,
                ]);
                SqlFile::execute('transactions/release_listing', ['listing_id' => $transaction->listing_id]);
                $transaction->refresh();
                TransactionActivity::recordEvent($transaction, $user, 'seller_unlock_accepted', 'The buyer accepted the seller’s request. The transaction was cancelled and the listing released.');
                TransactionActivity::recordConversationMessage($transaction, $user, 'The buyer accepted the seller’s request. The transaction was cancelled and the listing released.');
            } else {
                SqlFile::execute('transactions/decline_unlock', ['transaction_id' => $transaction->id]);
                $transaction->refresh();
                TransactionActivity::recordEvent($transaction, $user, 'seller_unlock_declined', 'The buyer declined the seller’s request. The meetup arrangement remains active.');
                TransactionActivity::recordConversationMessage($transaction, $user, 'The buyer declined the seller’s request. The meetup arrangement remains active.');
            }

            return $transaction->fresh([
                'listing:id,title,listing_status,quantity_available',
                'buyer:id,first_name,last_name,profile_photo_path',
                'seller:id,first_name,last_name,profile_photo_path',
                'events.actor:id,first_name,last_name',
                'reports',
            ]);
        });
        if ($transaction->transaction_status === 'cancelled') {
            Cache::forget(ListingController::POPULAR_CATEGORIES_CACHE_KEY);
        }

        return response()->json(['transaction' => TransactionPresenter::present($transaction, $user->id)]);
    }

    public function cancel(Request $request, Transaction $transaction): JsonResponse
    {
        $user = $request->user();
        TransactionAccess::ensureActiveAccount($user);
        TransactionAccess::ensureParticipant($transaction, $user);
        $request->merge([
            'cancellation_reason' => is_string($request->input('cancellation_reason'))
                ? trim($request->input('cancellation_reason'))
                : $request->input('cancellation_reason'),
        ]);
        $validated = $request->validate([
            'cancellation_reason' => ['required', 'string', 'max:1000'],
        ]);

        $transaction = DB::transaction(function () use ($transaction, $user, $validated): Transaction {
            $transaction = Transaction::query()
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(
                in_array($transaction->transaction_status, ['pending_agreement', 'meetup_arranged'], true),
                409,
                'Only a pending or meetup-arranged transaction can request cancellation.',
            );
            abort_if(
                $transaction->transaction_status === 'meetup_arranged' && $transaction->seller_id === $user->id,
                409,
                'Sellers must request to release an arranged meetup and allow the buyer to respond.',
            );
            abort_if($transaction->seller_unlock_requested_at !== null, 409, 'The transaction is already awaiting a release response.');
            abort_if($transaction->cancellation_requested_at !== null, 409, 'A cancellation request is already awaiting a response.');
            abort_if(
                $transaction->buyer_completion_confirmed_at !== null
                    || $transaction->seller_completion_confirmed_at !== null
                    || $transaction->buyer_payment_confirmed_at !== null
                    || $transaction->seller_payment_confirmed_at !== null,
                409,
                'Payment or handoff has already been confirmed. Report a problem instead of cancelling.',
            );

            $transaction->update([
                'cancellation_requested_by' => $user->id,
                'cancellation_requested_at' => now(),
                'cancellation_request_reason' => $validated['cancellation_reason'],
            ]);
            TransactionActivity::recordEvent($transaction, $user, 'cancellation_requested', 'A participant requested cancellation: '.$validated['cancellation_reason']);

            return $transaction->fresh([
                'listing:id,title,listing_status,quantity_available',
                'buyer:id,first_name,last_name,profile_photo_path',
                'seller:id,first_name,last_name,profile_photo_path',
                'events.actor:id,first_name,last_name',
                'reports',
            ]);
        });
        if ($transaction->transaction_status === 'cancelled') {
            Cache::forget(ListingController::POPULAR_CATEGORIES_CACHE_KEY);
        }

        return response()->json(['transaction' => TransactionPresenter::present($transaction, $user->id)]);
    }

    public function respondToCancellation(Request $request, Transaction $transaction): JsonResponse
    {
        $user = $request->user();
        TransactionAccess::ensureActiveAccount($user);
        TransactionAccess::ensureParticipant($transaction, $user);
        $validated = $request->validate(['decision' => ['required', 'in:accept,decline']]);

        $transaction = DB::transaction(function () use ($transaction, $user, $validated): Transaction {
            $transaction = Transaction::query()
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(
                in_array($transaction->transaction_status, ['pending_agreement', 'meetup_arranged'], true),
                409,
                'This transaction is no longer awaiting cancellation confirmation.',
            );
            abort_unless(
                $transaction->cancellation_requested_at !== null && $transaction->cancellation_requested_by !== null,
                409,
                'There is no active cancellation request.',
            );
            abort_unless($transaction->cancellation_requested_by !== $user->id, 409, 'You cannot respond to your own cancellation request.');
            abort_if(
                $transaction->buyer_completion_confirmed_at !== null
                    || $transaction->seller_completion_confirmed_at !== null
                    || $transaction->buyer_payment_confirmed_at !== null
                    || $transaction->seller_payment_confirmed_at !== null,
                409,
                'Payment or handoff has already been confirmed. Report a problem instead of cancelling.',
            );

            if (now()->greaterThanOrEqualTo(
                $transaction->cancellation_requested_at->copy()->addHours(PlatformSetting::cancellationResponseHours()),
            )) {
                SqlFile::execute('transactions/cancel', [
                    'transaction_id' => $transaction->id,
                    'cancelled_at' => now(),
                    'cancellation_reason' => 'The cancellation request was not answered before the response deadline.',
                    'preserve_cancellation_requested_at' => false,
                ]);
                SqlFile::execute('transactions/release_listing', ['listing_id' => $transaction->listing_id]);
                $transaction->refresh();
                TransactionEvent::query()->create([
                    'transaction_id' => $transaction->id,
                    'actor_id' => null,
                    'event_type' => 'cancellation_request_expired',
                    'event_description' => 'The cancellation request was not answered before the deadline. The transaction was cancelled and the listing released.',
                    'created_at' => now(),
                ]);
                TransactionActivity::notifyParticipants(
                    $transaction,
                    'The cancellation request was not answered before the deadline. The transaction was cancelled and the listing released.',
                );
            } elseif ($validated['decision'] === 'accept') {
                $reason = $transaction->cancellation_request_reason;
                SqlFile::execute('transactions/cancel', [
                    'transaction_id' => $transaction->id,
                    'cancelled_at' => now(),
                    'cancellation_reason' => $reason,
                    'preserve_cancellation_requested_at' => true,
                ]);
                SqlFile::execute('transactions/release_listing', ['listing_id' => $transaction->listing_id]);
                $transaction->refresh();
                TransactionActivity::recordEvent($transaction, $user, 'transaction_cancelled', 'Both participants agreed to cancel: '.$reason);
            } else {
                SqlFile::execute('transactions/decline_cancellation', ['transaction_id' => $transaction->id]);
                $transaction->refresh();
                TransactionActivity::recordEvent($transaction, $user, 'cancellation_declined', 'A participant declined the cancellation request. The transaction remains active.');
            }

            return $transaction->fresh([
                'listing:id,title,listing_status,quantity_available',
                'buyer:id,first_name,last_name,profile_photo_path',
                'seller:id,first_name,last_name,profile_photo_path',
                'events.actor:id,first_name,last_name',
                'reports',
            ]);
        });
        if ($transaction->transaction_status === 'cancelled') {
            Cache::forget(ListingController::POPULAR_CATEGORIES_CACHE_KEY);
        }

        return response()->json(['transaction' => TransactionPresenter::present($transaction, $user->id)]);
    }
}
