<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Category;
use App\Models\Listing;
use App\Models\Report;
use App\Models\Subcategory;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\AdminAlertEmail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ListingReportTest extends TestCase
{
    public function test_active_student_can_report_an_available_listing_for_admin_review(): void
    {
        Notification::fake();
        $seller = User::factory()->create();
        $reporter = User::factory()->create();
        $adminUser = User::factory()->create();
        Admin::query()->create([
            'user_id' => $adminUser->id,
            'role' => 'super_admin',
            'account_status' => 'active',
        ]);
        $listing = $this->createListing($seller);

        $this->actingAs($reporter)->postJson('/api/auth/reports', [
            'listing_id' => $listing->id,
            'reason' => 'Prohibited item',
            'description' => 'This item appears to be prohibited.',
        ])->assertCreated()
            ->assertJsonPath('message', 'Your report was submitted for review.')
            ->assertJsonPath('report.listing_id', $listing->id)
            ->assertJsonPath('report.report_status', 'pending')
            ->assertJsonMissingPath('report.reporter_id')
            ->assertJsonMissingPath('report.description');
        Notification::assertSentTo($adminUser, AdminAlertEmail::class);
        Notification::assertNotSentTo($reporter, AdminAlertEmail::class);

        $this->assertDatabaseHas('reports', [
            'reporter_id' => $reporter->id,
            'reported_user_id' => $seller->id,
            'listing_id' => $listing->id,
            'reason' => 'Prohibited item',
            'description' => 'This item appears to be prohibited.',
            'report_status' => 'pending',
        ]);
    }

    public function test_student_can_report_a_transaction_participant_and_view_only_their_own_report_history(): void
    {
        $seller = User::factory()->create();
        $reporter = User::factory()->create();
        $listing = $this->createListing($seller);
        $transaction = $this->createCompletedTransaction($listing, $reporter, $seller);

        $this->actingAs($reporter)->postJson('/api/auth/reports', [
            'reported_user_id' => $seller->id,
            'transaction_id' => $transaction->id,
            'reason' => 'Safety concern',
            'description' => 'The seller behaved inappropriately during our campus meetup.',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('transaction_id');

        $this->actingAs($reporter)->postJson('/api/auth/reports', [
            'reported_user_id' => $seller->id,
            'reason' => 'Safety concern',
            'description' => 'The seller behaved inappropriately during our campus meetup.',
        ])->assertCreated()->assertJsonPath('report.reported_user_id', $seller->id);

        $this->getJson('/api/auth/reports')
            ->assertOk()
            ->assertJsonPath('data.0.reported_user.id', $seller->id);

        $this->actingAs($seller)->getJson('/api/auth/reports')->assertJsonCount(0, 'data');
    }

    public function test_public_seller_profile_excludes_private_account_fields(): void
    {
        $seller = User::factory()->create([
            'college' => 'College of Engineering',
            'course' => 'BS Computer Science',
            'year_level' => '3rd Year',
        ]);

        $this->getJson('/api/users/'.$seller->id)
            ->assertOk()
            ->assertJsonPath('seller.name', $seller->first_name.' '.$seller->last_name)
            ->assertJsonPath('seller.college', 'College of Engineering')
            ->assertJsonMissingPath('seller.email')
            ->assertJsonMissingPath('seller.id_number')
            ->assertJsonMissingPath('seller.cor_path');
    }

    public function test_public_profile_shows_aggregate_marketplace_history_without_assigning_cancellation_fault(): void
    {
        $category = Category::query()->create(['category_name' => 'Trust Stats Books']);
        $subcategory = Subcategory::query()->create([
            'category_id' => $category->id,
            'subcategory_name' => 'Trust Stats Textbooks',
        ]);
        $makeListing = fn (User $owner): Listing => Listing::query()->create([
            'seller_id' => $owner->id,
            'category_id' => $category->id,
            'subcategory_id' => $subcategory->id,
            'title' => 'Trust statistics test item',
            'description' => 'Test listing for public profile trust statistics.',
            'price' => '125.00',
            'condition_rating' => 2,
            'listing_status' => 'available',
        ]);
        $seller = User::factory()->create();
        $this->createCompletedTransaction($makeListing($seller), User::factory()->create(), $seller);
        $this->createCompletedTransaction($makeListing($seller), User::factory()->create(), $seller);

        $buyer = User::factory()->create();
        $buyerSeller = User::factory()->create();
        $this->createCompletedTransaction($makeListing($buyerSeller), $buyer, $buyerSeller);

        $cancelledListing = $makeListing($seller);
        $cancelledTransaction = Transaction::query()->create([
            'listing_id' => $cancelledListing->id,
            'buyer_id' => User::factory()->create()->id,
            'seller_id' => $seller->id,
            'agreed_price' => $cancelledListing->price,
        ]);
        $cancelledTransaction->update([
            'transaction_status' => 'cancelled',
            'cancellation_reason' => 'Both participants agreed to cancel.',
            'cancelled_at' => now(),
        ]);

        $this->getJson('/api/users/'.$seller->id)
            ->assertOk()
            ->assertJsonPath('seller.completed_sales_count', 2)
            ->assertJsonPath('seller.completed_purchases_count', 0)
            ->assertJsonPath('seller.cancelled_transactions_count', 1)
            ->assertJsonPath('seller.is_repeat_seller', true);
        $this->getJson('/api/users/'.$buyer->id)
            ->assertOk()
            ->assertJsonPath('seller.completed_purchases_count', 1)
            ->assertJsonPath('seller.is_repeat_seller', false);
    }

    public function test_report_evidence_is_stored_privately_and_only_visible_to_reporter(): void
    {
        Storage::fake('local');
        $seller = User::factory()->create();
        $reporter = User::factory()->create();
        $otherStudent = User::factory()->create();
        $listing = $this->createListing($seller);

        $report = $this->actingAs($reporter)->postJson('/api/auth/reports', [
            'listing_id' => $listing->id,
            'reason' => 'Safety concern',
            'description' => 'Please review this report evidence.',
            'evidence' => UploadedFile::fake()->createWithContent('evidence.pdf', '%PDF-1.4 private evidence'),
        ])->assertCreated()->json('report');
        $evidencePath = Report::query()->findOrFail($report['id'])->evidence_path;
        Storage::disk('local')->assertExists($evidencePath);

        $this->actingAs($otherStudent)->get('/api/auth/reports/'.$report['id'].'/evidence')->assertForbidden();
        $this->actingAs($reporter)->get('/api/auth/reports/'.$report['id'].'/evidence')->assertOk();
    }

    public function test_submitted_listing_report_appears_in_the_admin_queue_and_can_be_reviewed(): void
    {
        $this->withHeader('Origin', 'http://localhost:5173');
        $seller = User::factory()->create();
        $reporter = User::factory()->create();
        $adminUser = User::factory()->create();
        Admin::query()->create([
            'user_id' => $adminUser->id,
            'role' => 'super_admin',
            'account_status' => 'active',
        ]);
        $listing = $this->createListing($seller);

        $report = $this->actingAs($reporter)->postJson('/api/auth/reports', [
            'listing_id' => $listing->id,
            'reason' => 'Inappropriate content',
            'description' => 'Please review the listing text.',
        ])->assertCreated()->json('report');

        $this->actingAs($adminUser)->getJson('/api/auth/admin/reports')
            ->assertOk()
            ->assertJsonPath('data.0.id', $report['id'])
            ->assertJsonPath('data.0.listing.id', $listing->id)
            ->assertJsonPath('data.0.reporter.id', $reporter->id);

        $this->patchJson('/api/auth/admin/reports/'.$report['id'], [
            'report_status' => 'in_review',
        ])->assertOk()->assertJsonPath('report.report_status', 'in_review');
    }

    public function test_listing_owner_cannot_report_their_own_listing(): void
    {
        $seller = User::factory()->create();
        $listing = $this->createListing($seller);

        $this->actingAs($seller)->postJson('/api/auth/reports', [
            'listing_id' => $listing->id,
            'reason' => 'Other',
            'description' => 'test report',
        ])->assertForbidden();

        $this->assertDatabaseCount('reports', 0);
    }

    public function test_inactive_accounts_and_unavailable_listings_cannot_be_reported(): void
    {
        $seller = User::factory()->create();
        $reporter = User::factory()->create(['account_status' => 'restricted']);
        $listing = $this->createListing($seller);

        $this->actingAs($reporter)->postJson('/api/auth/reports', [
            'listing_id' => $listing->id,
            'reason' => 'Other',
            'description' => 'Please review this.',
        ])->assertForbidden();

        $reporter->update(['account_status' => 'active']);
        $listing->update(['listing_status' => 'archived']);

        $this->postJson('/api/auth/reports', [
            'listing_id' => $listing->id,
            'reason' => 'Other',
            'description' => 'Please review this.',
        ])->assertNotFound();

        $this->assertDatabaseCount('reports', 0);
    }

    public function test_student_cannot_submit_a_second_open_report_for_the_same_listing(): void
    {
        $seller = User::factory()->create();
        $reporter = User::factory()->create();
        $listing = $this->createListing($seller);
        $payload = [
            'listing_id' => $listing->id,
            'reason' => 'Spam or misleading listing',
            'description' => 'This appears misleading.',
        ];

        $this->actingAs($reporter)->postJson('/api/auth/reports', $payload)->assertCreated();
        $this->postJson('/api/auth/reports', $payload)->assertConflict();

        $this->assertDatabaseCount('reports', 1);
    }

    public function test_report_requires_authentication_and_valid_reason_and_description(): void
    {
        $listing = $this->createListing(User::factory()->create());

        $this->postJson('/api/auth/reports', [
            'listing_id' => $listing->id,
            'reason' => 'Made up reason',
            'description' => '   ',
        ])->assertUnauthorized();

        $this->actingAs(User::factory()->create())->postJson('/api/auth/reports', [
            'listing_id' => $listing->id,
            'reason' => 'Made up reason',
            'description' => '   ',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['reason', 'description']);
    }

    private function createListing(User $seller): Listing
    {
        $parent = Category::query()->create(['category_name' => 'Books and Education']);
        $subcategory = Subcategory::query()->create([
            'category_id' => $parent->id,
            'subcategory_name' => 'Textbooks',
        ]);

        return Listing::query()->create([
            'seller_id' => $seller->id,
            'category_id' => $parent->id,
            'subcategory_id' => $subcategory->id,
            'title' => 'Used textbook',
            'description' => 'A textbook in good condition.',
            'price' => '125.00',
            'condition_rating' => 2,
            'listing_status' => 'available',
        ]);
    }
}
