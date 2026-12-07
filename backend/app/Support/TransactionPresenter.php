<?php

namespace App\Support;

use App\Models\Report;
use App\Models\Review;
use App\Models\Transaction;
use App\Models\TransactionEvent;
use App\Models\User;
use Carbon\Carbon;

final class TransactionPresenter
{
    public static function present(Transaction $transaction, int $currentUserId): array
    {
        return [
            'id' => $transaction->id,
            'current_user_role' => $transaction->buyer_id === $currentUserId ? 'buyer' : 'seller',
            'listing' => [
                'id' => $transaction->listing->id,
                'title' => $transaction->listing->title,
                'listing_status' => $transaction->listing->listing_status,
                'quantity_available' => (int) $transaction->listing->quantity_available,
            ],
            'buyer' => self::userPayload($transaction->buyer),
            'seller' => self::userPayload($transaction->seller),
            'transaction_status' => $transaction->transaction_status,
            'agreed_price' => $transaction->agreed_price,
            'updated_at' => $transaction->updated_at,
            'meetup_date' => $transaction->meetup_date?->toDateString(),
            'meetup_time' => $transaction->meetup_time?->format('H:i'),
            'meetup_at' => self::scheduledMeetupAt($transaction)?->toIso8601String(),
            'meetup_location' => $transaction->meetup_location,
            'meetup_location_id' => $transaction->meetup_location_id,
            'buyer_meetup_confirmed_at' => $transaction->buyer_meetup_confirmed_at,
            'seller_meetup_confirmed_at' => $transaction->seller_meetup_confirmed_at,
            'buyer_completion_confirmed_at' => $transaction->buyer_completion_confirmed_at,
            'seller_completion_confirmed_at' => $transaction->seller_completion_confirmed_at,
            'payment_method' => $transaction->payment_method,
            'buyer_payment_method_confirmed_at' => $transaction->buyer_payment_method_confirmed_at,
            'seller_payment_method_confirmed_at' => $transaction->seller_payment_method_confirmed_at,
            'buyer_payment_confirmed_at' => $transaction->buyer_payment_confirmed_at,
            'seller_payment_confirmed_at' => $transaction->seller_payment_confirmed_at,
            'seller_unlock_requested_at' => $transaction->seller_unlock_requested_at,
            'buyer_unlock_response_deadline' => $transaction->buyer_unlock_response_deadline,
            'cancellation_reason' => $transaction->cancellation_reason,
            'cancellation_requested_by' => $transaction->cancellation_requested_by,
            'cancellation_requested_at' => $transaction->cancellation_requested_at,
            'cancellation_request_reason' => $transaction->cancellation_request_reason,
            'cancelled_at' => $transaction->cancelled_at,
            'disputed_at' => $transaction->disputed_at,
            'completed_at' => $transaction->completed_at,
            'dispute' => self::disputePayload($transaction),
            'reviews' => $transaction->relationLoaded('reviews')
                ? $transaction->reviews->map(fn (Review $review): array => [
                    'id' => $review->id,
                    'reviewer_id' => $review->reviewer_id,
                    'reviewed_user_id' => $review->reviewed_user_id,
                    'rating' => $review->rating,
                    'comment' => $review->comment,
                    'created_at' => $review->created_at,
                    'reviewer' => $review->reviewer ? self::userPayload($review->reviewer) : null,
                    'moderation_status' => (int) $review->reviewer_id === $currentUserId
                        ? $review->moderation_status
                        : 'visible',
                    'moderation_reason' => (int) $review->reviewer_id === $currentUserId
                        && $review->moderation_status !== 'visible'
                            ? $review->moderation_reason
                            : null,
                ])->values()
                : [],
            'events' => $transaction->relationLoaded('events')
                ? $transaction->events->map(fn (TransactionEvent $event): array => [
                    'id' => $event->id,
                    'event_type' => $event->event_type,
                    'event_description' => $event->event_description,
                    'created_at' => $event->created_at,
                    'actor' => $event->actor ? self::userPayload($event->actor) : null,
                ])->values()
                : [],
        ];
    }

    public static function scheduledMeetupAt(Transaction $transaction): ?Carbon
    {
        if (! $transaction->meetup_date || ! $transaction->meetup_time) {
            return null;
        }

        return Carbon::createFromFormat(
            '!Y-m-d H:i',
            $transaction->meetup_date->toDateString().' '.$transaction->meetup_time->format('H:i'),
            config('campus.meetup_timezone'),
        );
    }

    public static function paymentMethodLabel(?string $paymentMethod): string
    {
        return match ($paymentMethod) {
            'cash' => 'cash',
            'bank_transfer' => 'bank transfer',
            'e_wallet' => 'e-wallet',
            default => 'an unspecified method',
        };
    }

    private static function disputePayload(Transaction $transaction): ?array
    {
        if (! $transaction->relationLoaded('reports')) {
            return null;
        }

        $report = $transaction->reports
            ->sortByDesc('created_at')
            ->first(fn (Report $report): bool => $report->transaction_id === $transaction->id && $report->is_transaction_dispute);
        if ($report === null) {
            return null;
        }

        return [
            'id' => $report->id,
            'reason' => $report->reason,
            'description' => $report->description,
            'report_status' => $report->report_status,
            'resolution_notes' => $report->resolution_notes,
            'created_at' => $report->created_at,
            'has_evidence' => $report->has_evidence,
        ];
    }

    private static function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'profile_photo_url' => $user->profilePhotoUrl(),
        ];
    }
}
