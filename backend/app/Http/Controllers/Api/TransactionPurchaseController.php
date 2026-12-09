<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Transaction;
use App\Models\User;
use App\Support\SqlFile;
use App\Support\TransactionAccess;
use App\Support\TransactionActivity;
use App\Support\TransactionPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TransactionPurchaseController extends Controller
{
    public function createFromConversation(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        TransactionAccess::ensureActiveAccount($user);
        $this->ensureVerifiedStudent($user);
        abort_unless($conversation->buyer_id === $user->id, 403, 'Only the buyer can request this purchase.');
        $this->ensureSellerAccountActive((int) $conversation->seller_id);
        abort_if($this->isBlockedRelationship($conversation->buyer_id, $conversation->seller_id), 409, 'Purchase requests between these accounts are unavailable.');

        [$transaction, $created] = DB::transaction(function () use ($conversation, $user): array {
            $this->lockVerifiedParticipants((int) $conversation->buyer_id, (int) $conversation->seller_id);
            $listing = Listing::query()
                ->whereKey($conversation->listing_id)
                ->lockForUpdate()
                ->firstOrFail();
            $lockedConversation = Conversation::query()
                ->whereKey($conversation->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($lockedConversation->buyer_id === $user->id, 403, 'Only the buyer can request this purchase.');
            abort_unless($listing->seller_id === $lockedConversation->seller_id, 409, 'The listing seller has changed.');
            abort_if($this->isBlockedRelationship($lockedConversation->buyer_id, $lockedConversation->seller_id), 409, 'Purchase requests between these accounts are unavailable.');
            $existingTransaction = $lockedConversation->transaction;
            if ($existingTransaction && in_array($existingTransaction->transaction_status, Transaction::ACTIVE_STATUSES, true)) {
                return [$existingTransaction->load([
                    'listing:id,title,listing_status,quantity_available',
                    'buyer:id,first_name,last_name,profile_photo_path',
                    'seller:id,first_name,last_name,profile_photo_path',
                ]), false];
            }

            abort_unless($listing->listing_status === 'available', 409, 'This listing is not available for a purchase request.');
            abort_if($listing->seller_id !== $lockedConversation->seller_id, 409, 'The listing seller has changed.');

            $transaction = Transaction::query()->create([
                'listing_id' => $listing->id,
                'buyer_id' => $lockedConversation->buyer_id,
                'seller_id' => $lockedConversation->seller_id,
                'agreed_price' => $listing->price,
                'transaction_status' => 'pending_agreement',
            ]);
            $listing->update(['listing_status' => 'pending_agreement']);
            $lockedConversation->update(['transaction_id' => $transaction->id]);
            $lockedConversation->messages()->create([
                'sender_id' => $user->id,
                'message_text' => 'Purchase request started for PHP '.number_format((float) $listing->price, 2, '.', '').'. Please confirm meetup details in the transaction.',
                'sent_at' => now(),
            ]);
            $lockedConversation->touch();
            TransactionActivity::recordEvent($transaction, $user, 'purchase_requested', 'The buyer requested to purchase this listing at the listed price.');

            return [$transaction->load([
                'listing:id,title,listing_status,quantity_available',
                'buyer:id,first_name,last_name,profile_photo_path',
                'seller:id,first_name,last_name,profile_photo_path',
            ]), true];
        });
        if ($created) {
            Cache::forget(ListingController::POPULAR_CATEGORIES_CACHE_KEY);
        }

        return response()->json([
            'transaction' => TransactionPresenter::present($transaction, $user->id),
        ], $created ? 201 : 200);
    }

    public function purchaseListing(Request $request, Listing $listing): JsonResponse
    {
        $user = $request->user();
        TransactionAccess::ensureActiveAccount($user);
        $this->ensureVerifiedStudent($user);
        abort_unless($listing->seller_id !== $user->id, 403, 'You cannot purchase your own listing.');
        $this->ensureSellerAccountActive((int) $listing->seller_id);
        abort_if($this->isBlockedRelationship($user->id, $listing->seller_id), 409, 'Purchase requests between these accounts are unavailable.');

        [$transaction, $created] = DB::transaction(function () use ($listing, $user): array {
            $expectedSellerId = (int) $listing->seller_id;
            $this->lockVerifiedParticipants((int) $user->id, $expectedSellerId);
            $listing = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();
            abort_unless($listing->seller_id !== $user->id, 403, 'You cannot purchase your own listing.');
            abort_unless((int) $listing->seller_id === $expectedSellerId, 409, 'The listing seller has changed. Refresh the listing and try again.');

            $conversation = Conversation::query()->firstOrCreate([
                'listing_id' => $listing->id,
                'buyer_id' => $user->id,
                'seller_id' => $listing->seller_id,
            ]);
            $conversation = Conversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            abort_if($this->isBlockedRelationship($conversation->buyer_id, $conversation->seller_id), 409, 'Purchase requests between these accounts are unavailable.');
            $existingTransaction = $conversation->transaction;
            if ($existingTransaction && in_array($existingTransaction->transaction_status, Transaction::ACTIVE_STATUSES, true)) {
                return [$existingTransaction->load([
                    'listing:id,title,listing_status,quantity_available',
                    'buyer:id,first_name,last_name,profile_photo_path',
                    'seller:id,first_name,last_name,profile_photo_path',
                ]), false];
            }

            abort_unless($listing->listing_status === 'available', 409, 'This listing is no longer available.');
            $transaction = Transaction::query()->create([
                'listing_id' => $listing->id,
                'buyer_id' => $user->id,
                'seller_id' => $listing->seller_id,
                'agreed_price' => $listing->price,
                'transaction_status' => 'pending_agreement',
            ]);
            $listing->update(['listing_status' => 'pending_agreement']);
            $conversation->update(['transaction_id' => $transaction->id]);
            $conversation->messages()->create([
                'sender_id' => $user->id,
                'message_text' => 'Purchase request started for PHP '.number_format((float) $listing->price, 2, '.', '').'. Please confirm meetup details in the transaction.',
                'sent_at' => now(),
            ]);
            $conversation->touch();
            TransactionActivity::recordEvent($transaction, $user, 'purchase_requested', 'The buyer requested to purchase this listing at the listed price.');

            return [$transaction->load([
                'listing:id,title,listing_status,quantity_available',
                'buyer:id,first_name,last_name,profile_photo_path',
                'seller:id,first_name,last_name,profile_photo_path',
            ]), true];
        });
        if ($created) {
            Cache::forget(ListingController::POPULAR_CATEGORIES_CACHE_KEY);
        }

        return response()->json([
            'transaction' => TransactionPresenter::present($transaction, $user->id),
        ], $created ? 201 : 200);
    }

    private function isBlockedRelationship(int $firstUserId, int $secondUserId): bool
    {
        return (bool) SqlFile::select('users/is_blocked_relationship', [
            'first_blocker_id' => $firstUserId,
            'first_blocked_id' => $secondUserId,
            'second_blocker_id' => $secondUserId,
            'second_blocked_id' => $firstUserId,
        ])[0]->is_blocked;
    }

    private function ensureSellerAccountActive(int $sellerId): void
    {
        $seller = User::query()->find($sellerId);
        $this->ensureVerifiedSeller($seller);
    }

    private function lockVerifiedParticipants(int $buyerId, int $sellerId): void
    {
        abort_unless($buyerId !== $sellerId, 403, 'You cannot purchase your own listing.');
        $participants = User::query()
            ->whereIn('id', [$buyerId, $sellerId])
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
        $buyer = $participants->get($buyerId);
        $seller = $participants->get($sellerId);

        $this->ensureVerifiedStudent($buyer);
        $this->ensureVerifiedSeller($seller);
    }

    private function ensureVerifiedSeller(?User $seller): void
    {
        abort_unless(
            $seller?->isVerifiedForCurrentAcademicYear(),
            409,
            'This seller is not currently verified for marketplace transactions.',
        );
    }

    private function ensureVerifiedStudent(?User $user): void
    {
        abort_unless(
            $user?->isVerifiedForCurrentAcademicYear(),
            403,
            'Verify your WMSU email and submit an approved COR for the current academic year before requesting a purchase.',
        );
    }
}
