<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Category;
use App\Models\Listing;
use App\Models\Report;
use App\Models\Review;
use App\Models\Subcategory;
use App\Models\Transaction;
use App\Models\User;
use Tests\TestCase;

class UserRiskIndicatorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_public_seller_profile_reports_no_risk_for_a_new_account(): void
    {
        $seller = User::factory()->create();

        $this->getJson('/api/users/'.$seller->id)
            ->assertOk()
            ->assertJsonPath('seller.risk.level', 'clear')
            ->assertJsonCount(0, 'seller.risk.reasons')
            ->assertJsonMissingPath('seller.risk.score');
    }

    public function test_public_seller_profile_warns_when_reports_disputes_and_low_reviews_accumulate(): void
    {
        $seller = User::factory()->create();
        $listing = $this->createListing($seller);
        $buyer = User::factory()->create();
        $reporter = User::factory()->create();

        foreach (range(1, 3) as $index) {
            Report::query()->create([
                'reporter_id' => $reporter->id,
                'reported_user_id' => $seller->id,
                'listing_id' => $listing->id,
                'reason' => 'Safety concern',
                'description' => 'Upheld report '.$index,
                'report_status' => 'resolved',
            ]);
        }
        Report::query()->create([
            'reporter_id' => $reporter->id,
            'reported_user_id' => $seller->id,
            'listing_id' => $listing->id,
            'reason' => 'Safety concern',
            'description' => 'Report still awaiting moderation.',
            'report_status' => 'pending',
        ]);

        $reviewedTransaction = $this->makeTransaction($listing, $buyer, $seller);
        Review::query()->create([
            'transaction_id' => $reviewedTransaction->id,
            'reviewer_id' => $buyer->id,
            'reviewed_user_id' => $seller->id,
            'rating' => 1,
            'comment' => 'Never showed up at the meetup point.',
            'moderation_status' => 'visible',
        ]);

        $this->getJson('/api/users/'.$seller->id)
            ->assertOk()
            ->assertJsonPath('seller.risk.level', 'high')
            ->assertJsonFragment(['key' => 'resolved_reports', 'label' => 'Reports upheld by moderation', 'count' => 3])
            ->assertJsonFragment(['key' => 'unresolved_reports', 'label' => 'Reports awaiting moderation', 'count' => 1])
            ->assertJsonFragment(['key' => 'low_reviews', 'label' => 'Low-rated reviews', 'count' => 1]);
    }

    public function test_listing_detail_includes_the_seller_risk_indicator(): void
    {
        $seller = User::factory()->verified()->create();
        $listing = $this->createListing($seller);

        $this->getJson('/api/listings/'.$listing->id)
            ->assertOk()
            ->assertJsonPath('listing.seller.risk.level', 'clear');
    }

    public function test_admin_student_list_includes_the_risk_indicator(): void
    {
        $admin = $this->createAdmin();
        $student = User::factory()->create();
        $reporter = User::factory()->create();

        foreach (range(1, 2) as $index) {
            Report::query()->create([
                'reporter_id' => $reporter->id,
                'reported_user_id' => $student->id,
                'reason' => 'Other',
                'description' => 'Unresolved report '.$index,
                'report_status' => 'pending',
            ]);
        }

        $this->actingAs($admin)
            ->getJson('/api/auth/admin/students?search='.$student->email)
            ->assertOk()
            ->assertJsonPath('data.0.id', $student->id)
            ->assertJsonPath('data.0.risk.level', 'caution')
            ->assertJsonPath('data.0.risk.score', 4);
    }

    private function createListing(User $seller): Listing
    {
        $category = Category::query()->firstOrCreate(['category_name' => 'Risk Test Books']);
        $subcategory = Subcategory::query()->firstOrCreate([
            'category_id' => $category->id,
            'subcategory_name' => 'Risk Test Textbooks',
        ]);

        return Listing::query()->create([
            'seller_id' => $seller->id,
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'title' => 'Risk indicator test item',
            'description' => 'A listing used to test the trust indicator.',
            'price' => '100.00',
            'condition_rating' => 2,
            'listing_status' => 'available',
        ]);
    }

    private function makeTransaction(Listing $listing, User $buyer, User $seller): Transaction
    {
        return Transaction::query()->create([
            'listing_id' => $listing->id,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'agreed_price' => $listing->price,
        ]);
    }

    private function createAdmin(): User
    {
        $user = User::factory()->create();
        Admin::query()->create([
            'user_id' => $user->id,
            'role' => 'super_admin',
            'account_status' => 'active',
        ]);

        return $user;
    }
}
