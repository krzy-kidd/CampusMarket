<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Support\SqlFile;
use App\Support\TransactionAccess;
use App\Support\TransactionActivity;
use App\Support\TransactionPresenter;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransactionProgressController extends Controller
{
    public function proposeMeetup(Request $request, Transaction $transaction): JsonResponse
    {
        $user = $request->user();
        TransactionAccess::ensureActiveAccount($user);
        TransactionAccess::ensureParticipant($transaction, $user);
        abort_unless(
            in_array($transaction->transaction_status, ['pending_agreement', 'meetup_arranged'], true),
            409,
            'Meetup details can only be updated while the purchase request is active.',
        );
        abort_if($transaction->cancellation_requested_at !== null, 409, 'A cancellation request is awaiting a response.');
        abort_if(
            $transaction->seller_unlock_requested_at !== null,
            409,
            'The transaction is awaiting the buyer’s response to a release request.',
        );

        $campusToday = Carbon::now(config('campus.meetup_timezone'))->toDateString();

        $validated = $request->validate([
            'meetup_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$campusToday],
            'meetup_time' => ['required', 'date_format:H:i'],
            'meetup_location_id' => ['nullable', 'integer', 'min:1'],
            'meetup_location' => ['nullable', 'string', 'min:3', 'max:255', 'required_without:meetup_location_id'],
        ]);
        $meetupAt = Carbon::createFromFormat(
            '!Y-m-d H:i',
            $validated['meetup_date'].' '.$validated['meetup_time'],
            config('campus.meetup_timezone'),
        );
        if ($meetupAt->lessThanOrEqualTo(now())) {
            throw ValidationException::withMessages([
                'meetup_time' => ['Choose a future meetup time.'],
            ]);
        }

        $transaction = DB::transaction(function () use ($transaction, $user, $validated): Transaction {
            $transaction = Transaction::query()
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(
                in_array($transaction->transaction_status, ['pending_agreement', 'meetup_arranged'], true),
                409,
                'Meetup details can only be updated while the purchase request is active.',
            );
            abort_if($transaction->cancellation_requested_at !== null, 409, 'A cancellation request is awaiting a response.');
            abort_if(
                $transaction->seller_unlock_requested_at !== null,
                409,
                'The transaction is awaiting the buyer’s response to a release request.',
            );
            $isReschedule = $transaction->transaction_status === 'meetup_arranged';
            abort_if(
                $isReschedule && (
                    $transaction->buyer_completion_confirmed_at !== null
                    || $transaction->seller_completion_confirmed_at !== null
                    || $transaction->buyer_payment_confirmed_at !== null
                    || $transaction->seller_payment_confirmed_at !== null
                ),
                409,
                'Payment or handoff has already been confirmed. Report a problem instead of rescheduling.',
            );

            $meetupLocationId = $validated['meetup_location_id'] ?? null;
            $meetupLocation = trim($validated['meetup_location'] ?? '');
            if ($meetupLocationId !== null) {
                $selectedLocation = SqlFile::select('transactions/find_active_campus_location', [
                    'location_id' => $meetupLocationId,
                ])[0] ?? null;
                if ($selectedLocation === null) {
                    throw ValidationException::withMessages([
                        'meetup_location_id' => ['Choose an active campus meetup location.'],
                    ]);
                }
                $meetupLocation = $selectedLocation->name;
            }
            $detailsChanged = $transaction->meetup_date?->toDateString() !== $validated['meetup_date']
                || $transaction->meetup_time?->format('H:i') !== $validated['meetup_time']
                || (int) ($transaction->meetup_location_id ?? 0) !== (int) ($meetupLocationId ?? 0)
                || ($meetupLocationId === null && $transaction->meetup_location !== $meetupLocation);
            abort_if(
                $isReschedule && ! $detailsChanged,
                409,
                'Change at least one meetup detail to request a reschedule.',
            );

            $confirmedAt = now();
            $buyerConfirmedAt = $user->id === $transaction->buyer_id
                ? $confirmedAt
                : ($detailsChanged ? null : $transaction->buyer_meetup_confirmed_at);
            $sellerConfirmedAt = $user->id === $transaction->seller_id
                ? $confirmedAt
                : ($detailsChanged ? null : $transaction->seller_meetup_confirmed_at);
            $bothConfirmed = $buyerConfirmedAt !== null && $sellerConfirmedAt !== null;
            SqlFile::execute('transactions/update_meetup', [
                'transaction_id' => $transaction->id,
                'meetup_date' => $validated['meetup_date'],
                'meetup_time' => $validated['meetup_time'],
                'meetup_location' => $meetupLocation,
                'meetup_location_id' => $meetupLocationId,
                'buyer_meetup_confirmed_at' => $buyerConfirmedAt,
                'seller_meetup_confirmed_at' => $sellerConfirmedAt,
                'reset_reminder_24h' => $detailsChanged,
                'reset_reminder_2h' => $detailsChanged,
                'transaction_status' => $bothConfirmed ? 'meetup_arranged' : 'pending_agreement',
            ]);
            $transaction->refresh();

            if ($bothConfirmed) {
                $transaction->listing()->update(['listing_status' => 'locked']);
                TransactionActivity::recordEvent($transaction, $user, 'meetup_arranged', 'Both participants confirmed the meetup details.');
            } else {
                if ($isReschedule) {
                    $transaction->listing()->update(['listing_status' => 'pending_agreement']);
                }
                TransactionActivity::recordEvent(
                    $transaction,
                    $user,
                    $isReschedule ? 'meetup_reschedule_requested' : 'meetup_proposed',
                    $isReschedule
                        ? 'A participant proposed new meetup details. Both participants must confirm the new plan.'
                        : 'A participant proposed or confirmed meetup details.',
                );
            }

            return $transaction->fresh([
                'listing:id,title,listing_status,quantity_available',
                'buyer:id,first_name,last_name,profile_photo_path',
                'seller:id,first_name,last_name,profile_photo_path',
                'events.actor:id,first_name,last_name',
                'reports',
            ]);
        });

        return response()->json(['transaction' => TransactionPresenter::present($transaction, $user->id)]);
    }

    public function confirmPaymentMethod(Request $request, Transaction $transaction): JsonResponse
    {
        $user = $request->user();
        TransactionAccess::ensureActiveAccount($user);
        TransactionAccess::ensureParticipant($transaction, $user);
        $validated = $request->validate([
            'payment_method' => ['required', 'in:cash,bank_transfer,e_wallet'],
        ]);

        $transaction = DB::transaction(function () use ($transaction, $user, $validated): Transaction {
            $transaction = Transaction::query()
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($transaction->transaction_status === 'meetup_arranged', 409, 'Both participants must confirm meetup details before setting a payment method.');
            abort_if($transaction->cancellation_requested_at !== null, 409, 'A cancellation request is awaiting a response.');
            abort_if($transaction->seller_unlock_requested_at !== null, 409, 'The transaction is awaiting the buyer’s response to a release request.');
            abort_if(
                $transaction->buyer_completion_confirmed_at !== null
                    || $transaction->seller_completion_confirmed_at !== null
                    || $transaction->buyer_payment_confirmed_at !== null
                    || $transaction->seller_payment_confirmed_at !== null,
                409,
                'The payment method is locked after payment or handoff confirmation. Report a problem if the plan needs to change.',
            );

            $isBuyer = $transaction->buyer_id === $user->id;
            $paymentMethodChanged = $transaction->payment_method !== $validated['payment_method'];
            $ownMethodConfirmation = $isBuyer
                ? $transaction->buyer_payment_method_confirmed_at
                : $transaction->seller_payment_method_confirmed_at;
            abort_if(
                ! $paymentMethodChanged && $ownMethodConfirmation !== null,
                409,
                'You have already confirmed this payment method.',
            );

            $confirmedAt = now();
            SqlFile::execute('transactions/set_payment_method', [
                'transaction_id' => $transaction->id,
                'payment_method' => $validated['payment_method'],
                'buyer_is_actor' => $isBuyer,
                'buyer_confirmed_at' => $isBuyer ? $confirmedAt : null,
                'clear_buyer_confirmation' => $paymentMethodChanged && ! $isBuyer,
                'seller_is_actor' => ! $isBuyer,
                'seller_confirmed_at' => $isBuyer ? null : $confirmedAt,
                'clear_seller_confirmation' => $paymentMethodChanged && $isBuyer,
            ]);
            $transaction->refresh();

            $methodLabel = TransactionPresenter::paymentMethodLabel($transaction->payment_method);
            $action = $paymentMethodChanged ? 'payment_method_proposed' : 'payment_method_confirmed';
            $description = $paymentMethodChanged
                ? 'A participant proposed '.$methodLabel.' as the payment method. Both participants must confirm the method.'
                : 'A participant confirmed '.$methodLabel.' as the payment method.';
            TransactionActivity::recordEvent($transaction, $user, $action, $description);

            return $transaction->fresh([
                'listing:id,title,listing_status,quantity_available',
                'buyer:id,first_name,last_name,profile_photo_path',
                'seller:id,first_name,last_name,profile_photo_path',
                'events.actor:id,first_name,last_name',
                'reports',
            ]);
        });

        return response()->json(['transaction' => TransactionPresenter::present($transaction, $user->id)]);
    }

    public function confirmPayment(Request $request, Transaction $transaction): JsonResponse
    {
        $user = $request->user();
        TransactionAccess::ensureActiveAccount($user);
        TransactionAccess::ensureParticipant($transaction, $user);

        $transaction = DB::transaction(function () use ($transaction, $user): Transaction {
            $transaction = Transaction::query()
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($transaction->transaction_status === 'meetup_arranged', 409, 'The meetup must be arranged before confirming payment.');
            abort_if($transaction->cancellation_requested_at !== null, 409, 'A cancellation request is awaiting a response.');
            abort_if($transaction->seller_unlock_requested_at !== null, 409, 'The transaction is awaiting the buyer’s response to a release request.');
            abort_unless(
                $transaction->payment_method !== null
                    && $transaction->buyer_payment_method_confirmed_at !== null
                    && $transaction->seller_payment_method_confirmed_at !== null,
                409,
                'Both participants must confirm the payment method before confirming payment.',
            );

            $isBuyer = $transaction->buyer_id === $user->id;
            $ownPaymentConfirmation = $isBuyer
                ? $transaction->buyer_payment_confirmed_at
                : $transaction->seller_payment_confirmed_at;
            abort_if($ownPaymentConfirmation !== null, 409, 'You have already confirmed your side of the payment.');

            if ($transaction->payment_method === 'cash') {
                $meetupAt = TransactionPresenter::scheduledMeetupAt($transaction);
                abort_unless($meetupAt, 409, 'A scheduled meetup time is required before confirming cash payment.');
                abort_if($meetupAt->isFuture(), 409, 'Cash payment can be confirmed at or after the scheduled meetup time.');
            }

            $bothPaymentsConfirmed = $isBuyer
                ? $transaction->seller_payment_confirmed_at !== null
                : $transaction->buyer_payment_confirmed_at !== null;
            $bothHandoffsConfirmed = $transaction->buyer_completion_confirmed_at !== null
                && $transaction->seller_completion_confirmed_at !== null;
            $willComplete = $bothPaymentsConfirmed && $bothHandoffsConfirmed;
            $confirmedAt = now();
            SqlFile::execute('transactions/confirm_payment', [
                'transaction_id' => $transaction->id,
                'buyer_is_actor' => $isBuyer,
                'buyer_confirmed_at' => $isBuyer ? $confirmedAt : null,
                'seller_is_actor' => ! $isBuyer,
                'seller_confirmed_at' => $isBuyer ? null : $confirmedAt,
                'complete_transaction' => $willComplete,
                'release_listing_claim' => $willComplete,
                'set_completed_at' => $willComplete,
                'completed_at' => $willComplete ? $confirmedAt : null,
            ]);
            $transaction->refresh();

            if ($willComplete) {
                $this->markTransactionListingCompleted($transaction);
            }

            $description = $willComplete
                ? 'Both participants confirmed payment and item handoff. The transaction is complete.'
                : ($isBuyer
                    ? 'The buyer confirmed that payment was sent using '.TransactionPresenter::paymentMethodLabel($transaction->payment_method).'.'
                    : 'The seller confirmed receipt of payment using '.TransactionPresenter::paymentMethodLabel($transaction->payment_method).'.');
            TransactionActivity::recordEvent(
                $transaction,
                $user,
                $willComplete ? 'transaction_completed' : 'payment_confirmed',
                $description,
            );

            return $transaction->fresh([
                'listing:id,title,listing_status,quantity_available',
                'buyer:id,first_name,last_name,profile_photo_path',
                'seller:id,first_name,last_name,profile_photo_path',
                'events.actor:id,first_name,last_name',
                'reports',
            ]);
        });

        return response()->json(['transaction' => TransactionPresenter::present($transaction, $user->id)]);
    }

    public function confirmCompletion(Request $request, Transaction $transaction): JsonResponse
    {
        $user = $request->user();
        TransactionAccess::ensureActiveAccount($user);
        TransactionAccess::ensureParticipant($transaction, $user);

        $transaction = DB::transaction(function () use ($transaction, $user): Transaction {
            $transaction = Transaction::query()
                ->whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($transaction->transaction_status === 'meetup_arranged', 409, 'The meetup must be arranged before confirming handoff.');
            abort_if($transaction->cancellation_requested_at !== null, 409, 'A cancellation request is awaiting a response.');
            abort_if(
                $transaction->seller_unlock_requested_at !== null,
                409,
                'The transaction is awaiting the buyer’s response to a release request.',
            );
            abort_unless(
                $transaction->payment_method !== null
                    && $transaction->buyer_payment_method_confirmed_at !== null
                    && $transaction->seller_payment_method_confirmed_at !== null,
                409,
                'Both participants must confirm the payment method before confirming item handoff.',
            );
            $meetupAt = TransactionPresenter::scheduledMeetupAt($transaction);
            abort_unless($meetupAt, 409, 'A scheduled meetup time is required before confirming handoff.');
            abort_if($meetupAt->isFuture(), 409, 'Handoff confirmation is available at or after the scheduled meetup time.');

            $isBuyer = $transaction->buyer_id === $user->id;
            $ownHandoffConfirmation = $isBuyer
                ? $transaction->buyer_completion_confirmed_at
                : $transaction->seller_completion_confirmed_at;
            abort_if($ownHandoffConfirmation !== null, 409, 'You have already confirmed the item handoff.');

            $bothHandoffsConfirmed = $isBuyer
                ? $transaction->seller_completion_confirmed_at !== null
                : $transaction->buyer_completion_confirmed_at !== null;
            $bothPaymentsConfirmed = $transaction->buyer_payment_confirmed_at !== null
                && $transaction->seller_payment_confirmed_at !== null;
            $willComplete = $bothHandoffsConfirmed && $bothPaymentsConfirmed;
            $confirmedAt = now();
            SqlFile::execute('transactions/confirm_handoff', [
                'transaction_id' => $transaction->id,
                'buyer_is_actor' => $isBuyer,
                'buyer_confirmed_at' => $isBuyer ? $confirmedAt : null,
                'seller_is_actor' => ! $isBuyer,
                'seller_confirmed_at' => $isBuyer ? null : $confirmedAt,
                'complete_transaction' => $willComplete,
                'release_listing_claim' => $willComplete,
                'set_completed_at' => $willComplete,
                'completed_at' => $willComplete ? $confirmedAt : null,
            ]);
            $transaction->refresh();

            if ($willComplete) {
                $this->markTransactionListingCompleted($transaction);
            }

            $role = $isBuyer ? 'buyer' : 'seller';
            TransactionActivity::recordEvent(
                $transaction,
                $user,
                $willComplete ? 'transaction_completed' : 'completion_confirmed',
                $willComplete
                    ? 'Both participants confirmed payment and item handoff. The transaction is complete.'
                    : 'The '.$role.' confirmed item handoff.',
            );

            return $transaction->fresh([
                'listing:id,title,listing_status,quantity_available',
                'buyer:id,first_name,last_name,profile_photo_path',
                'seller:id,first_name,last_name,profile_photo_path',
                'events.actor:id,first_name,last_name',
                'reports',
            ]);
        });

        return response()->json(['transaction' => TransactionPresenter::present($transaction, $user->id)]);
    }

    private function markTransactionListingCompleted(Transaction $transaction): void
    {
        $transaction->listing()->lockForUpdate()->firstOrFail();
        abort_unless(
            SqlFile::execute('transactions/complete_listing_quantity', [
                'listing_id' => $transaction->listing_id,
            ]) === 1,
            409,
            'This listing has no remaining stock.',
        );
        Cache::forget(ListingController::POPULAR_CATEGORIES_CACHE_KEY);
    }
}
