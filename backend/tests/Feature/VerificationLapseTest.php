<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Notification as CampusNotification;
use App\Models\User;
use App\Models\Verification;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class VerificationLapseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_unverified_participant_can_finish_an_active_transaction_but_not_start_another(): void
    {
        Notification::fake();
        $buyer = User::factory()->verified()->create();
        $seller = User::factory()->verified()->create();
        $listing = $this->createListing($seller);
        $conversation = $this->createConversation($buyer, $seller, $listing);

        $transactionId = $this->actingAs($buyer)
            ->postJson('/api/auth/conversations/'.$conversation->id.'/transactions')
            ->assertCreated()
            ->json('transaction.id');

        // The buyer loses verification, e.g. after a new academic year starts.
        Verification::query()->where('user_id', $buyer->id)->delete();

        $this->actingAs($buyer)->postJson('/api/auth/conversations/'.$conversation->id.'/messages', [
            'message_text' => 'I can still finish our meetup.',
        ])->assertCreated();

        $otherSeller = User::factory()->verified()->create();
        $otherListing = $this->createListing($otherSeller);
        $this->actingAs($buyer)->postJson('/api/auth/conversations', [
            'listing_id' => $otherListing->id,
            'message_text' => 'Is this still available?',
        ])->assertForbidden();

        // Close the in-flight deal: buyer requests cancellation, seller accepts.
        $this->actingAs($buyer)->postJson('/api/auth/transactions/'.$transactionId.'/cancel', [
            'cancellation_reason' => 'No longer needed.',
        ])->assertOk();
        $this->actingAs($seller)->postJson('/api/auth/transactions/'.$transactionId.'/cancel-response', [
            'decision' => 'accept',
        ])->assertOk();

        $this->actingAs($buyer)->postJson('/api/auth/conversations/'.$conversation->id.'/messages', [
            'message_text' => 'Thanks for understanding.',
        ])->assertForbidden();
    }

    public function test_both_parties_are_notified_once_when_a_participant_loses_verification(): void
    {
        Notification::fake();
        $buyer = User::factory()->verified()->create();
        $seller = User::factory()->verified()->create();
        $listing = $this->createListing($seller);
        $conversation = $this->createConversation($buyer, $seller, $listing);
        $this->actingAs($buyer)->postJson('/api/auth/conversations/'.$conversation->id.'/transactions')->assertCreated();

        $this->artisan('transactions:notify-lapsed-verifications')->assertSuccessful();
        $this->assertSame(0, $this->lapsedNotificationCount());

        Verification::query()->where('user_id', $buyer->id)->delete();

        $this->artisan('transactions:notify-lapsed-verifications')->assertSuccessful();
        $this->assertSame(2, $this->lapsedNotificationCount());
        $this->assertDatabaseHas('notifications', [
            'user_id' => $buyer->id,
            'notification_type' => 'transaction_verification_lapsed',
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $seller->id,
            'notification_type' => 'transaction_verification_lapsed',
        ]);

        $this->artisan('transactions:notify-lapsed-verifications')->assertSuccessful();
        $this->assertSame(2, $this->lapsedNotificationCount());
    }

    private function lapsedNotificationCount(): int
    {
        return CampusNotification::query()
            ->where('notification_type', 'transaction_verification_lapsed')
            ->count();
    }

    private function createListing(User $seller): Listing
    {
        $category = Category::query()->firstOrCreate(['category_name' => 'Textbooks']);

        return Listing::query()->create([
            'seller_id' => $seller->id,
            'category_id' => $category->id,
            'title' => 'Course textbook',
            'description' => 'Used textbook in good condition.',
            'price' => '250.00',
            'condition_rating' => 2,
            'listing_status' => 'available',
        ]);
    }

    private function createConversation(User $buyer, User $seller, Listing $listing): Conversation
    {
        return Conversation::query()->create([
            'listing_id' => $listing->id,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
        ]);
    }
}
