<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Category;
use App\Models\Listing;
use App\Models\Review;
use App\Models\Subcategory;
use App\Models\User;
use Tests\TestCase;

class ReviewModerationTest extends TestCase
{
    public function test_only_admins_can_moderate_and_history_is_preserved_after_restore(): void
    {
        $seller = User::factory()->create();
        $reviewer = User::factory()->create();
        $listing = $this->createReportListing($seller);
        $transaction = $this->createCompletedTransaction($listing, $reviewer, $seller);
        $review = Review::query()->create([
            'transaction_id' => $transaction->id,
            'reviewer_id' => $reviewer->id,
            'reviewed_user_id' => $seller->id,
            'rating' => 1,
            'comment' => 'A review that needs moderation.',
            'created_at' => now(),
        ]);
        $adminUser = User::factory()->create();
        Admin::query()->create([
            'user_id' => $adminUser->id,
            'role' => 'verification_admin',
            'account_status' => 'active',
        ]);

        $this->actingAs($reviewer)->patchJson('/api/auth/admin/reviews/'.$review->id, [
            'action' => 'hidden',
            'reason' => 'Contains personal information.',
        ])->assertForbidden();

        $this->withHeader('Origin', 'http://localhost:5173')->actingAs($adminUser)
            ->patchJson('/api/auth/admin/reviews/'.$review->id, [
                'action' => 'hidden',
                'reason' => 'Contains personal information.',
            ])->assertOk()->assertJsonPath('review.moderation_status', 'hidden');

        $this->assertDatabaseHas('notifications', [
            'user_id' => $reviewer->id,
            'notification_type' => 'review_moderation',
            'message' => 'Your review is hidden from public profiles. Reason: Contains personal information.',
        ]);
        $this->actingAs($reviewer)->getJson('/api/auth/transactions/'.$transaction->id)
            ->assertOk()
            ->assertJsonPath('transaction.reviews.0.moderation_status', 'hidden')
            ->assertJsonPath('transaction.reviews.0.moderation_reason', 'Contains personal information.');
        $this->actingAs($seller)->getJson('/api/auth/transactions/'.$transaction->id)
            ->assertOk()
            ->assertJsonCount(0, 'transaction.reviews');

        $this->getJson('/api/users/'.$seller->id)->assertJsonPath('seller.rating_count', 0);

        $this->withHeader('Origin', 'http://localhost:5173')->actingAs($adminUser)->patchJson('/api/auth/admin/reviews/'.$review->id, [
            'action' => 'restored',
            'reason' => 'Personal information was removed.',
        ])->assertOk()->assertJsonPath('review.moderation_status', 'visible');
        $this->assertDatabaseHas('notifications', [
            'user_id' => $reviewer->id,
            'notification_type' => 'review_moderation',
            'message' => 'Your review is visible on public profiles again. Note: Personal information was removed.',
        ]);
        $this->getJson('/api/auth/admin/reviews/'.$review->id.'/history')
            ->assertOk()->assertJsonCount(2, 'history');
        $this->getJson('/api/users/'.$seller->id)->assertJsonPath('seller.rating_count', 1);
    }

    private function createReportListing(User $seller): Listing
    {
        $category = Category::query()->create(['category_name' => 'Books and Education']);
        $subcategory = Subcategory::query()->create([
            'category_id' => $category->id,
            'subcategory_name' => 'Textbooks',
        ]);

        return Listing::query()->create([
            'seller_id' => $seller->id,
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'title' => 'Moderation test item',
            'description' => 'A test item for review moderation.',
            'price' => '10.00',
            'condition_rating' => 2,
            'listing_status' => 'available',
        ]);
    }
}
