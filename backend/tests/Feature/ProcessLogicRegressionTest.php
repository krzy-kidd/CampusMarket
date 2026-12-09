<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Report;
use App\Models\Transaction;
use App\Models\User;
use App\Support\SqlFile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProcessLogicRegressionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_dismissing_listing_report_restores_listing_even_with_prior_transaction_dispute(): void
    {
        $admin = $this->createAdmin('verification_admin');
        $seller = User::factory()->verified()->create();
        $buyer = User::factory()->verified()->create();
        $reporter = User::factory()->verified()->create();
        $listing = $this->createListing($seller, ['quantity_available' => 2]);

        $transaction = $this->createCompletedTransaction($listing, $buyer, $seller);
        SqlFile::execute('reports/insert_transaction_dispute', [
            'reporter_id' => $buyer->id,
            'reported_user_id' => $seller->id,
            'listing_id' => $listing->id,
            'transaction_id' => $transaction->id,
            'reason' => 'Other',
            'description' => 'Prior disputed transaction on this multi-quantity listing.',
            'evidence_path' => null,
        ]);

        $listingReport = Report::query()->create([
            'reporter_id' => $reporter->id,
            'listing_id' => $listing->id,
            'reason' => 'Spam or misleading listing',
            'description' => 'Testing report dismissal restoration.',
            'report_status' => 'pending',
        ]);
        SqlFile::execute('listings/hide_for_report_review', [
            'listing_id' => $listing->id,
            'hidden_at' => now(),
        ]);

        $this->actingAs($admin)
            ->patchJson('/api/auth/admin/reports/'.$listingReport->id, [
                'report_status' => 'dismissed',
                'resolution_notes' => 'No policy issue found.',
            ])
            ->assertOk();

        $listing->refresh();
        $this->assertSame('available', $listing->listing_status);
        $this->assertNull($listing->admin_report_review_hidden_at);
    }

    public function test_admin_can_restore_listing_hidden_by_resolved_report_when_photos_remain(): void
    {
        $admin = $this->createAdmin('verification_admin');
        $seller = User::factory()->verified()->create();
        $reporter = User::factory()->verified()->create();
        $listing = $this->createListing($seller);

        $report = Report::query()->create([
            'reporter_id' => $reporter->id,
            'listing_id' => $listing->id,
            'reason' => 'Other',
            'description' => 'Needs manual review.',
            'report_status' => 'pending',
        ]);
        SqlFile::execute('listings/hide_for_report_review', [
            'listing_id' => $listing->id,
            'hidden_at' => now(),
        ]);

        // Unresolved report still blocks manual restore.
        $this->actingAs($admin)
            ->patchJson('/api/auth/admin/listings/'.$listing->id.'/restore', [
                'reason' => 'Trying too early.',
            ])
            ->assertStatus(409);

        // Resolving without deleting photos allows restoring the listing.
        $this->actingAs($admin)
            ->patchJson('/api/auth/admin/reports/'.$report->id, [
                'report_status' => 'resolved',
                'resolution_notes' => 'Seller updated the details offline.',
            ])
            ->assertOk();

        $this->actingAs($admin)
            ->patchJson('/api/auth/admin/listings/'.$listing->id.'/restore', [
                'reason' => 'Listing verified safe to publish again.',
            ])
            ->assertOk()
            ->assertJsonPath('listing_status', 'available');

        $listing->refresh();
        $this->assertSame('available', $listing->listing_status);
        $this->assertNull($listing->admin_report_review_hidden_at);
        $this->assertNull($listing->admin_moderated_at);
    }

    public function test_suspending_student_and_deactivating_admin_revokes_sessions_and_tokens(): void
    {
        $superAdmin = $this->createAdmin('super_admin');
        $student = User::factory()->verified()->create();
        $subAdminUser = $this->createAdmin('verification_admin');
        $subAdmin = Admin::query()->where('user_id', $subAdminUser->id)->firstOrFail();

        $studentToken = $student->createToken('mobile')->plainTextToken;
        $adminToken = $subAdminUser->createToken('admin-cli')->plainTextToken;

        DB::table('sessions')->insert([
            [
                'id' => 'student-session-1',
                'user_id' => $student->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'PHPUnit',
                'payload' => base64_encode('test'),
                'last_activity' => time(),
            ],
            [
                'id' => 'admin-session-1',
                'user_id' => $subAdminUser->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'PHPUnit',
                'payload' => base64_encode('test'),
                'last_activity' => time(),
            ],
        ]);

        $this->actingAs($superAdmin)
            ->patchJson('/api/auth/admin/students/'.$student->id, [
                'account_status' => 'suspended',
            ])
            ->assertOk();

        $this->assertDatabaseMissing('sessions', ['id' => 'student-session-1']);
        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->actingAs($superAdmin)
            ->patchJson('/api/auth/admin/admins/'.$subAdmin->id, [
                'account_status' => 'deactivated',
            ])
            ->assertOk();

        $this->assertDatabaseMissing('sessions', ['id' => 'admin-session-1']);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.$studentToken)
            ->getJson('/api/auth/me')
            ->assertUnauthorized();
        $this->withHeader('Authorization', 'Bearer '.$adminToken)
            ->getJson('/api/auth/me')
            ->assertUnauthorized();
    }

    public function test_propose_meetup_validates_date_against_campus_timezone(): void
    {
        // 2026-06-10 18:30:00 UTC is 2026-06-11 02:30:00 Asia/Manila.
        $this->travelTo(CarbonImmutable::create(2026, 6, 10, 18, 30, 0, 'UTC'));

        $buyer = User::factory()->verified()->create();
        $seller = User::factory()->verified()->create();
        $listing = $this->createListing($seller);
        $conversation = Conversation::query()->create([
            'listing_id' => $listing->id,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
        ]);

        $transactionId = $this->actingAs($buyer)
            ->postJson('/api/auth/conversations/'.$conversation->id.'/transactions')
            ->assertCreated()
            ->json('transaction.id');

        // UTC date (2026-06-10) is already yesterday in Manila and must fail validation.
        $this->actingAs($seller)
            ->postJson('/api/auth/transactions/'.$transactionId.'/meetup', [
                'meetup_date' => '2026-06-10',
                'meetup_time' => '10:00',
                'meetup_location' => 'Main library entrance',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('meetup_date');

        // Campus date (2026-06-11) is today in Manila and must pass.
        $this->actingAs($seller)
            ->postJson('/api/auth/transactions/'.$transactionId.'/meetup', [
                'meetup_date' => '2026-06-11',
                'meetup_time' => '10:00',
                'meetup_location' => 'Main library entrance',
            ])
            ->assertOk()
            ->assertJsonPath('transaction.meetup_date', '2026-06-11');
    }

    public function test_transaction_dispute_payload_orders_same_second_disputes_by_latest_id(): void
    {
        $buyer = User::factory()->verified()->create();
        $seller = User::factory()->verified()->create();
        $listing = $this->createListing($seller);
        $conversation = Conversation::query()->create([
            'listing_id' => $listing->id,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
        ]);
        $transactionId = $this->actingAs($buyer)
            ->postJson('/api/auth/conversations/'.$conversation->id.'/transactions')
            ->assertCreated()
            ->json('transaction.id');
        $transaction = Transaction::query()->findOrFail($transactionId);
        $transaction->update([
            'transaction_status' => 'meetup_arranged',
            'meetup_date' => now()->addDay()->toDateString(),
            'meetup_time' => '12:00',
            'meetup_location' => 'Main library entrance',
            'buyer_meetup_confirmed_at' => now(),
            'seller_meetup_confirmed_at' => now(),
        ]);
        $transaction->update([
            'transaction_status' => 'disputed',
            'disputed_at' => now(),
        ]);

        $timestamp = CarbonImmutable::create(2026, 6, 15, 9, 0, 0, 'UTC');
        $firstReportId = DB::table('reports')->insertGetId([
            'reporter_id' => $buyer->id,
            'reported_user_id' => $seller->id,
            'listing_id' => $listing->id,
            'transaction_id' => $transaction->id,
            'is_transaction_dispute' => true,
            'reason' => 'Other',
            'description' => 'First dispute reason',
            'report_status' => 'resolved',
            'resolution_notes' => 'Unlocked once',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $secondReportId = DB::table('reports')->insertGetId([
            'reporter_id' => $seller->id,
            'reported_user_id' => $buyer->id,
            'listing_id' => $listing->id,
            'transaction_id' => $transaction->id,
            'is_transaction_dispute' => true,
            'reason' => 'Safety concern',
            'description' => 'Second dispute reason',
            'report_status' => 'pending',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        $this->actingAs($buyer)
            ->getJson('/api/auth/transactions/'.$transaction->id)
            ->assertOk()
            ->assertJsonPath('transaction.dispute.id', $secondReportId)
            ->assertJsonPath('transaction.dispute.description', 'Second dispute reason')
            ->assertJsonPath('transaction.dispute.report_status', 'pending');

        $this->assertGreaterThan($firstReportId, $secondReportId);
    }

    private function createAdmin(string $role): User
    {
        $user = User::factory()->create();
        Admin::query()->create([
            'user_id' => $user->id,
            'role' => $role,
            'account_status' => 'active',
        ]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createListing(User $seller, array $overrides = []): Listing
    {
        $category = Category::query()->firstOrCreate(['category_name' => 'Textbooks']);

        return Listing::query()->create(array_merge([
            'seller_id' => $seller->id,
            'category_id' => $category->id,
            'title' => 'Regression Test Textbook',
            'description' => 'Textbook for regression testing.',
            'price' => '200.00',
            'condition_rating' => 2,
            'listing_status' => 'available',
            'quantity_available' => 1,
        ], $overrides));
    }
}
