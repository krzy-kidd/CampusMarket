<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Admin;
use App\Models\AdminNotice;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\Message;
use App\Models\Notification;
use App\Models\Report;
use App\Models\Review;
use App\Models\Transaction;
use App\Models\TransactionEvent;
use App\Models\User;
use App\Models\Verification;
use App\Models\VerificationAttempt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_sub_admin_can_moderate_marketplace_but_not_manage_system_settings_or_accounts(): void
    {
        $admin = $this->createAdmin('verification_admin');

        $this->actingAs($admin)->getJson('/api/auth/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('role', 'verification_admin')
            ->assertJsonMissingPath('total_students')
            ->assertJsonCount(6, 'monthly_analytics');

        $this->getJson('/api/auth/admin/verifications')->assertOk();
        $this->getJson('/api/auth/admin/reports')->assertOk();
        $this->getJson('/api/auth/admin/disputes')->assertOk();
        $this->getJson('/api/auth/admin/reviews')->assertOk();
        $this->getJson('/api/auth/admin/listings')->assertOk();
        $this->getJson('/api/auth/admin/students')->assertForbidden();
        $this->getJson('/api/auth/admin/academic-years')->assertForbidden();
        $this->getJson('/api/auth/admin/categories')->assertForbidden();
        $this->getJson('/api/auth/admin/campus-locations')->assertForbidden();
        $this->postJson('/api/auth/admin/campus-locations', [
            'name' => 'North Campus Hall',
            'zone' => 'North Campus',
        ])->assertForbidden();
        $this->getJson('/api/auth/admin/admins')->assertForbidden();
        $this->getJson('/api/auth/admin/platform-settings')->assertForbidden();
        $this->patchJson('/api/auth/admin/platform-settings', [
            'seller_unlock_response_hours' => 48,
        ])->assertForbidden();
        $this->getJson('/api/auth/admin/audit-logs')->assertForbidden();
    }

    public function test_admin_listing_moderation_includes_ordered_listing_photos(): void
    {
        $admin = $this->createAdmin('verification_admin');
        $seller = User::factory()->create();
        $category = Category::query()->create(['category_name' => 'Textbooks']);
        $imageDisk = (string) config('campus.listing_image_disk', 'public');
        Storage::fake($imageDisk);

        $listing = Listing::query()->create([
            'seller_id' => $seller->id,
            'category_id' => $category->id,
            'title' => 'Moderation photo listing',
            'description' => 'A textbook with a visible photo.',
            'price' => '250.00',
            'condition_rating' => 2,
            'listing_status' => 'available',
        ]);
        ListingImage::query()->create([
            'listing_id' => $listing->id,
            'image_url' => 'listings/'.$seller->id.'/'.$listing->id.'/second.jpg',
            'position' => 1,
        ]);
        ListingImage::query()->create([
            'listing_id' => $listing->id,
            'image_url' => 'listings/'.$seller->id.'/'.$listing->id.'/first.jpg',
            'position' => 0,
        ]);

        $response = $this->actingAs($admin)->getJson('/api/auth/admin/listings')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Moderation photo listing')
            ->assertJsonPath('data.0.images.0.position', 0);

        $this->assertStringEndsWith(
            'listings/'.$seller->id.'/'.$listing->id.'/first.jpg',
            $response->json('data.0.images.0.public_url'),
        );
    }

    public function test_super_admin_can_add_and_deactivate_campus_meetup_locations(): void
    {
        $admin = $this->createAdmin('super_admin');

        $this->actingAs($admin)->postJson('/api/auth/admin/campus-locations', [
            'name' => 'North Campus Hall',
            'zone' => 'North Campus',
            'description' => 'Meet in the public entrance area.',
        ])->assertCreated();
        $this->postJson('/api/auth/admin/campus-locations', [
            'name' => 'North Campus Hall',
            'zone' => 'North Campus',
        ])->assertConflict();

        $location = DB::table('campus_locations')->where('name', 'North Campus Hall')->first();
        $this->assertNotNull($location);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'campus_location_created',
            'target_type' => 'campus_location',
            'target_id' => $location->id,
        ]);
        $this->actingAs($admin)->getJson('/api/auth/admin/campus-locations')
            ->assertOk()
            ->assertJsonFragment(['name' => 'North Campus Hall', 'zone' => 'North Campus']);
        $this->actingAs($admin)->patchJson('/api/auth/admin/campus-locations/'.$location->id, [
            'is_active' => false,
        ])->assertOk();
        $this->getJson('/api/auth/campus-meetup-locations')
            ->assertOk()
            ->assertJsonMissing(['name' => 'North Campus Hall']);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'campus_location_deactivated',
            'target_type' => 'campus_location',
            'target_id' => $location->id,
        ]);
    }

    public function test_verification_admin_dashboard_shows_only_their_cor_review_totals(): void
    {
        $admin = $this->createAdmin('verification_admin');
        $otherAdmin = $this->createAdmin('verification_admin');
        $academicYear = AcademicYear::query()->create([
            'academic_year' => '2026-2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_current' => true,
        ]);

        $createAttempt = function (string $status, ?User $reviewer) use ($academicYear): void {
            $student = User::factory()->create();
            $verification = Verification::query()->create([
                'user_id' => $student->id,
                'academic_year_id' => $academicYear->id,
                'cor_file_path' => 'cor/'.$student->id.'/document.pdf',
                'submission_status' => $status,
                'submitted_at' => now(),
                'reviewed_at' => $reviewer ? now() : null,
                'reviewed_by' => $reviewer?->id,
            ]);

            VerificationAttempt::query()->create([
                'verification_id' => $verification->id,
                'user_id' => $student->id,
                'academic_year_id' => $academicYear->id,
                'attempt_number' => 1,
                'cor_file_path' => 'cor/'.$student->id.'/document.pdf',
                'submission_status' => $status,
                'submitted_at' => now(),
                'reviewed_at' => $reviewer ? now() : null,
                'reviewed_by' => $reviewer?->id,
            ]);
        };

        $createAttempt('approved', $admin);
        $createAttempt('rejected', $otherAdmin);
        $createAttempt('pending', null);

        $this->actingAs($admin)->getJson('/api/auth/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('pending_verifications', 1)
            ->assertJsonPath('reviews_by_admin', 1)
            ->assertJsonPath('approvals_by_admin', 1)
            ->assertJsonPath('rejections_by_admin', 0)
            ->assertJsonMissingPath('total_students')
            ->assertJsonPath('pending_reports', 0)
            ->assertJsonPath('pending_disputes', 0)
            ->assertJsonPath('active_listings', 0)
            ->assertJsonCount(6, 'monthly_analytics');
    }

    public function test_pending_verification_queue_includes_student_profile_photo_url(): void
    {
        $admin = $this->createAdmin('verification_admin');
        $academicYear = AcademicYear::query()->create([
            'academic_year' => '2026-2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_current' => true,
        ]);
        $student = User::factory()->create([
            'profile_photo_path' => 'profile-photos/pending-student.jpg',
        ]);
        Verification::query()->create([
            'user_id' => $student->id,
            'academic_year_id' => $academicYear->id,
            'cor_file_path' => 'cor/'.$student->id.'/document.pdf',
            'submission_status' => 'pending',
            'submitted_at' => now(),
        ]);

        $this->actingAs($admin)->getJson('/api/auth/admin/verifications')
            ->assertOk()
            ->assertJsonPath('data.0.user.profile_photo_url', $student->profilePhotoUrl());
    }

    public function test_super_admin_dashboard_includes_six_month_student_and_listing_analytics(): void
    {
        $admin = $this->createAdmin('super_admin');
        $student = User::factory()->create(['created_at' => now()->startOfMonth()]);
        $category = Category::query()->create([
            'category_name' => 'Books',
            'description' => 'Books and textbooks',
        ]);
        Listing::query()->create([
            'seller_id' => $student->id,
            'category_id' => $category->id,
            'title' => 'Calculus textbook',
            'description' => 'Used textbook',
            'price' => 100,
            'condition_rating' => 4,
            'created_at' => now()->startOfMonth(),
        ]);

        $this->actingAs($admin)->getJson('/api/auth/admin/dashboard')
            ->assertOk()
            ->assertJsonCount(6, 'monthly_analytics')
            ->assertJsonPath('monthly_analytics.5.students', 1)
            ->assertJsonPath('monthly_analytics.5.listings', 1);
    }

    public function test_admin_accounts_can_inspect_only_their_own_student_views_without_writes(): void
    {
        $admin = $this->createAdmin('verification_admin');
        $student = User::factory()->create();
        $otherStudent = User::factory()->create();
        $category = Category::query()->create([
            'category_name' => 'Books',
            'description' => 'Books and textbooks',
        ]);
        $academicYear = AcademicYear::query()->create([
            'academic_year' => '2026-2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_current' => true,
        ]);
        $studentVerification = Verification::query()->create([
            'user_id' => $student->id,
            'academic_year_id' => $academicYear->id,
            'cor_file_path' => 'cor/'.$student->id.'/document.pdf',
            'submission_status' => 'approved',
            'submitted_at' => now(),
            'reviewed_at' => now(),
            'reviewed_by' => $admin->id,
        ]);
        VerificationAttempt::query()->create([
            'verification_id' => $studentVerification->id,
            'user_id' => $student->id,
            'academic_year_id' => $academicYear->id,
            'attempt_number' => 1,
            'cor_file_path' => 'cor/'.$student->id.'/document.pdf',
            'submission_status' => 'approved',
            'submitted_at' => now(),
            'reviewed_at' => now(),
            'reviewed_by' => $admin->id,
        ]);
        Listing::query()->create([
            'seller_id' => $admin->id,
            'category_id' => $category->id,
            'title' => 'Admin preview listing',
            'description' => 'Owned by the signed-in admin',
            'price' => 100,
            'condition_rating' => 4,
        ]);
        $studentListing = Listing::query()->create([
            'seller_id' => $student->id,
            'category_id' => $category->id,
            'title' => 'Another student listing',
            'description' => 'Must not appear in the admin account view',
            'price' => 100,
            'condition_rating' => 4,
        ]);
        $otherListing = Listing::query()->create([
            'seller_id' => $otherStudent->id,
            'category_id' => $category->id,
            'title' => 'Other student item',
            'description' => 'Owned by a different student',
            'price' => 100,
            'condition_rating' => 4,
        ]);
        $ownConversation = Conversation::query()->create([
            'listing_id' => $studentListing->id,
            'buyer_id' => $admin->id,
            'seller_id' => $student->id,
        ]);
        $otherConversation = Conversation::query()->create([
            'listing_id' => $otherListing->id,
            'buyer_id' => $student->id,
            'seller_id' => $otherStudent->id,
        ]);
        $incomingMessage = Message::query()->create([
            'conversation_id' => $ownConversation->id,
            'sender_id' => $student->id,
            'message_text' => 'Admin account message',
            'sent_at' => now(),
        ]);
        $ownTransaction = Transaction::query()->create([
            'listing_id' => $studentListing->id,
            'buyer_id' => $admin->id,
            'seller_id' => $student->id,
            'agreed_price' => '100.00',
            'transaction_status' => 'pending_agreement',
        ]);
        Transaction::query()->create([
            'listing_id' => $otherListing->id,
            'buyer_id' => $student->id,
            'seller_id' => $otherStudent->id,
            'agreed_price' => '100.00',
            'transaction_status' => 'pending_agreement',
        ]);
        $ownConversation->update(['transaction_id' => $ownTransaction->id]);
        Notification::query()->create([
            'user_id' => $admin->id,
            'notification_type' => 'transaction_update',
            'message' => 'Admin account notification',
            'action_url' => '/transactions/'.$ownTransaction->id,
        ]);
        Notification::query()->create([
            'user_id' => $student->id,
            'notification_type' => 'transaction_update',
            'message' => 'Student notification',
        ]);

        $this->actingAs($admin)->getJson('/api/auth/verification/status')
            ->assertOk()
            ->assertJsonPath('status', 'not_submitted');
        $this->getJson('/api/auth/verification/history')->assertOk()->assertJsonCount(0, 'attempts');
        $this->getJson('/api/auth/listings')
            ->assertOk()
            ->assertJsonFragment(['title' => 'Admin preview listing'])
            ->assertJsonMissing(['title' => 'Another student listing']);
        $this->getJson('/api/auth/conversations')
            ->assertOk()
            ->assertJsonCount(1, 'conversations')
            ->assertJsonPath('conversations.0.id', $ownConversation->id);
        $this->getJson('/api/auth/conversations/'.$ownConversation->id)->assertOk();
        $this->assertNull($incomingMessage->fresh()->read_at);
        $this->getJson('/api/auth/conversations/'.$otherConversation->id)->assertNotFound();
        $this->getJson('/api/auth/notifications')
            ->assertOk()
            ->assertJsonCount(1, 'notifications')
            ->assertJsonPath('notifications.0.message', 'Admin account notification');
        $this->getJson('/api/auth/transactions')
            ->assertOk()
            ->assertJsonCount(1, 'transactions')
            ->assertJsonPath('transactions.0.id', $ownTransaction->id);

        $this->postJson('/api/auth/verification/cor')->assertForbidden();
        $this->postJson('/api/auth/listings')->assertForbidden();
        $this->postJson('/api/auth/reports')->assertForbidden();
        $this->postJson('/api/auth/conversations')->assertForbidden();
        $this->postJson('/api/auth/notifications/read-all')->assertForbidden();
    }

    public function test_super_admin_can_manage_academic_years_and_categories_with_audit_logs(): void
    {
        $admin = $this->createAdmin('super_admin');

        $this->actingAs($admin)->postJson('/api/auth/admin/academic-years', [
            'academic_year' => '2025-2026',
            'start_date' => '2025-07-01',
            'end_date' => '2026-06-30',
            'is_current' => true,
        ])->assertCreated();
        $this->postJson('/api/auth/admin/academic-years', [
            'academic_year' => '2025-2026-overlap',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
        ])->assertUnprocessable()->assertJsonValidationErrors('start_date');

        $this->actingAs($admin)->postJson('/api/auth/admin/academic-years', [
            'academic_year' => '2026-2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_current' => true,
        ])->assertCreated();

        $this->assertDatabaseHas('academic_years', ['academic_year' => '2025-2026', 'is_current' => 0]);
        $this->assertDatabaseHas('academic_years', ['academic_year' => '2026-2027', 'is_current' => 1]);

        $root = $this->actingAs($admin)->postJson('/api/auth/admin/categories', [
            'category_name' => 'Books',
            'description' => 'Textbooks and other books',
        ])->assertCreated()->json('category');
        $this->postJson('/api/auth/admin/categories', [
            'category_name' => 'Books',
        ])->assertUnprocessable();

        $child = $this->postJson('/api/auth/admin/subcategories', [
            'category_id' => $root['id'],
            'subcategory_name' => 'Engineering',
        ])->assertCreated()->json('subcategory');

        $this->postJson('/api/auth/admin/subcategories', [
            'category_id' => $root['id'],
            'subcategory_name' => 'Engineering',
        ])->assertUnprocessable()->assertJsonValidationErrors('subcategory_name');

        $otherRoot = $this->postJson('/api/auth/admin/categories', [
            'category_name' => 'Supplies',
        ])->assertCreated()->json('category');
        $this->patchJson('/api/auth/admin/subcategories/'.$child['id'], [
            'subcategory_name' => 'Engineering books',
        ])->assertOk();

        $this->deleteJson('/api/auth/admin/categories/'.$root['id'])->assertConflict();
        $this->assertGreaterThanOrEqual(4, $this->getJson('/api/auth/admin/audit-logs')->assertOk()->json('total'));
    }

    public function test_super_admin_catalog_updates_return_validation_errors_instead_of_server_errors(): void
    {
        $admin = $this->createAdmin('super_admin');
        $this->actingAs($admin);

        $year = $this->postJson('/api/auth/admin/academic-years', [
            'academic_year' => '2025-2026',
            'start_date' => '2025-07-01',
            'end_date' => '2026-06-30',
        ])->assertCreated()->json('academic_year');

        // Moving only the start date past the existing end date must be a
        // validation error, not a database check-constraint failure.
        $this->patchJson('/api/auth/admin/academic-years/'.$year['id'], [
            'start_date' => '2026-07-01',
        ])->assertUnprocessable()->assertJsonValidationErrors('end_date');

        $first = $this->postJson('/api/auth/admin/categories', ['category_name' => 'Books'])
            ->assertCreated()->json('category');
        $second = $this->postJson('/api/auth/admin/categories', ['category_name' => 'Supplies'])
            ->assertCreated()->json('category');
        $child = $this->postJson('/api/auth/admin/subcategories', [
            'category_id' => $first['id'],
            'subcategory_name' => 'Engineering',
        ])->assertCreated()->json('subcategory');
        $this->postJson('/api/auth/admin/subcategories', [
            'category_id' => $second['id'],
            'subcategory_name' => 'Engineering',
        ])->assertCreated();

        // A category-only move into a category that already has the same
        // subcategory name must be a validation error, not a unique-key 500.
        $this->patchJson('/api/auth/admin/subcategories/'.$child['id'], [
            'category_id' => $second['id'],
        ])->assertUnprocessable()->assertJsonValidationErrors('subcategory_name');
    }

    public function test_super_admin_can_manage_students_reports_and_admin_accounts(): void
    {
        $admin = $this->createAdmin('super_admin');
        $student = User::factory()->create([
            'profile_photo_path' => 'profile-photos/student.jpg',
        ]);

        $this->actingAs($admin)->getJson('/api/auth/admin/students?search='.$student->email)
            ->assertOk()
            ->assertJsonPath('data.0.id', $student->id)
            ->assertJsonPath('data.0.profile_photo_url', $student->profilePhotoUrl());

        $this->patchJson('/api/auth/admin/students/'.$student->id, ['account_status' => 'suspended'])
            ->assertOk()
            ->assertJsonPath('student.account_status', 'suspended');

        $this->postJson('/api/auth/admin/admins', [
            'first_name' => 'Review',
            'last_name' => 'Admin',
            'email' => 'review@wmsu.edu.ph',
            'password' => 'Review123',
            'password_confirmation' => 'Review123',
        ])->assertCreated()->assertJsonPath('admin.role', 'verification_admin');

        $reviewAdmin = Admin::query()->whereHas('user', fn ($query) => $query->where('email', 'review@wmsu.edu.ph'))->firstOrFail();
        $this->assertTrue(Hash::check('Review123', $reviewAdmin->user->password));

        $reporter = User::factory()->create();
        $report = Report::query()->create([
            'reporter_id' => $reporter->id,
            'reason' => 'Suspicious behavior',
            'description' => 'Test report',
            'report_status' => 'pending',
            'created_at' => now(),
        ]);

        $this->patchJson('/api/auth/admin/reports/'.$report->id, [
            'report_status' => 'resolved',
            'resolution_notes' => 'Reviewed and resolved.',
        ])->assertOk()->assertJsonPath('report.report_status', 'resolved');

        $this->assertDatabaseHas('audit_logs', ['action' => 'student_status_updated', 'target_id' => $student->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin_created', 'target_id' => $reviewAdmin->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'report_status_updated', 'target_id' => $report->id]);
    }

    public function test_super_admin_can_delete_only_deactivated_students_and_their_related_data(): void
    {
        $admin = $this->createAdmin('super_admin');
        $student = User::factory()->create(['account_status' => 'active']);
        $buyer = User::factory()->create();
        $listingOwner = User::factory()->create();
        $imageDisk = (string) config('campus.listing_image_disk', 'public');
        Storage::fake($imageDisk);
        Storage::fake('local');
        $imagePath = 'listings/'.$student->id.'/item.jpg';
        $corPath = 'cor/'.$student->id.'/document.pdf';
        Storage::disk($imageDisk)->put($imagePath, 'image');
        Storage::disk('local')->put($corPath, 'cor');

        $academicYear = AcademicYear::query()->create([
            'academic_year' => '2026-2027',
            'start_date' => '2026-08-01',
            'end_date' => '2027-07-31',
            'is_current' => true,
        ]);
        $category = Category::query()->create(['category_name' => 'Textbooks']);
        $listing = Listing::query()->create([
            'seller_id' => $student->id,
            'category_id' => $category->id,
            'title' => 'Student textbook',
            'description' => 'A used textbook.',
            'price' => '100.00',
            'condition_rating' => 2,
            'listing_status' => 'available',
        ]);
        $listingImage = ListingImage::query()->create([
            'listing_id' => $listing->id,
            'image_url' => $imagePath,
            'position' => 0,
        ]);
        $verification = Verification::query()->create([
            'user_id' => $student->id,
            'academic_year_id' => $academicYear->id,
            'cor_file_path' => $corPath,
            'submission_status' => 'pending',
            'submitted_at' => now(),
        ]);
        $attempt = VerificationAttempt::query()->create([
            'verification_id' => $verification->id,
            'user_id' => $student->id,
            'academic_year_id' => $academicYear->id,
            'attempt_number' => 1,
            'cor_file_path' => $corPath,
            'submission_status' => 'pending',
            'submitted_at' => now(),
        ]);
        $verification->update(['current_attempt_id' => $attempt->id]);
        $conversation = Conversation::query()->create([
            'listing_id' => $listing->id,
            'buyer_id' => $buyer->id,
            'seller_id' => $student->id,
        ]);
        $transaction = $this->createCompletedTransaction($listing, $buyer, $student);
        $conversation->update(['transaction_id' => $transaction->id]);
        $buyerListing = Listing::query()->create([
            'seller_id' => $listingOwner->id,
            'category_id' => $category->id,
            'title' => 'Pending purchase item',
            'description' => 'An item in a pending purchase.',
            'price' => '75.00',
            'condition_rating' => 2,
            'listing_status' => 'pending_agreement',
        ]);
        $buyerConversation = Conversation::query()->create([
            'listing_id' => $buyerListing->id,
            'buyer_id' => $student->id,
            'seller_id' => $listingOwner->id,
        ]);
        $buyerTransaction = Transaction::query()->create([
            'listing_id' => $buyerListing->id,
            'buyer_id' => $student->id,
            'seller_id' => $listingOwner->id,
            'agreed_price' => '75.00',
            'transaction_status' => 'pending_agreement',
        ]);
        $buyerConversation->update(['transaction_id' => $buyerTransaction->id]);
        $message = Message::query()->create([
            'conversation_id' => $conversation->id,
            'sender_id' => $student->id,
            'message_text' => 'Thanks for buying.',
            'sent_at' => now(),
        ]);
        $review = Review::query()->create([
            'transaction_id' => $transaction->id,
            'reviewer_id' => $student->id,
            'reviewed_user_id' => $buyer->id,
            'rating' => 5,
            'comment' => 'Great buyer.',
        ]);
        $adminId = Admin::query()->where('user_id', $admin->id)->value('id');
        DB::table('review_moderation_history')->insert([
            'review_id' => $review->id,
            'admin_id' => $adminId,
            'action' => 'hidden',
            'reason' => 'Test moderation history cleanup.',
            'created_at' => now(),
        ]);
        DB::table('listing_moderation_history')->insert([
            'listing_id' => $listing->id,
            'admin_id' => $adminId,
            'action' => 'archived',
            'reason' => 'Test listing moderation history cleanup.',
            'created_at' => now(),
        ]);
        $report = Report::query()->create([
            'reporter_id' => $buyer->id,
            'reported_user_id' => $student->id,
            'listing_id' => $listing->id,
            'transaction_id' => $transaction->id,
            'reason' => 'Other',
            'description' => 'Test report.',
            'report_status' => 'pending',
        ]);
        $event = TransactionEvent::query()->create([
            'transaction_id' => $transaction->id,
            'actor_id' => $student->id,
            'event_type' => 'test_event',
            'event_description' => 'Test event.',
        ]);
        $notification = Notification::query()->create([
            'user_id' => $student->id,
            'notification_type' => 'test',
            'message' => 'Test notification.',
        ]);
        $adminNotice = AdminNotice::query()->create([
            'sender_id' => $admin->id,
            'recipient_id' => $student->id,
            'subject' => 'Test notice',
            'body' => 'Test notice body.',
            'created_at' => now(),
        ]);

        $this->actingAs($admin)->deleteJson('/api/auth/admin/students/'.$student->id)
            ->assertConflict();
        $this->patchJson('/api/auth/admin/students/'.$student->id, [
            'account_status' => 'deactivated',
        ])->assertOk();
        $this->deleteJson('/api/auth/admin/students/'.$admin->id)->assertConflict();

        $this->deleteJson('/api/auth/admin/students/'.$student->id)
            ->assertOk()
            ->assertJsonPath('message', 'Deactivated student account and related data deleted.')
            ->assertJsonPath('warning', null);

        $this->assertDatabaseMissing('users', ['id' => $student->id]);
        $this->assertDatabaseHas('users', ['id' => $buyer->id]);
        foreach ([
            ['listings', $listing->id],
            ['listing_images', $listingImage->id],
            ['conversations', $conversation->id],
            ['transactions', $transaction->id],
            ['transactions', $buyerTransaction->id],
            ['conversations', $buyerConversation->id],
            ['messages', $message->id],
            ['reviews', $review->id],
            ['reports', $report->id],
            ['transaction_events', $event->id],
            ['notifications', $notification->id],
            ['admin_notices', $adminNotice->id],
            ['verifications', $verification->id],
            ['verification_attempts', $attempt->id],
        ] as [$table, $id]) {
            $this->assertDatabaseMissing($table, ['id' => $id]);
        }
        $this->assertDatabaseMissing('review_moderation_history', ['review_id' => $review->id]);
        $this->assertDatabaseMissing('listing_moderation_history', ['listing_id' => $listing->id]);
        $this->assertDatabaseHas('listings', [
            'id' => $buyerListing->id,
            'listing_status' => 'available',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'student_deleted',
            'target_type' => 'user',
            'target_id' => $student->id,
        ]);
        Storage::disk($imageDisk)->assertMissing($imagePath);
        Storage::disk('local')->assertMissing($corPath);
    }

    public function test_super_admin_role_transfer_preserves_one_active_super_admin(): void
    {
        $admin = $this->createAdmin('super_admin');
        $nextAdminUser = User::factory()->create();
        $nextAdmin = Admin::query()->create([
            'user_id' => $nextAdminUser->id,
            'role' => 'verification_admin',
            'account_status' => 'active',
        ]);

        $this->actingAs($admin)->patchJson('/api/auth/admin/admins/'.$nextAdmin->id, [
            'role' => 'super_admin',
        ])->assertOk();

        $this->assertDatabaseHas('admins', [
            'user_id' => $admin->id,
            'role' => 'verification_admin',
            'account_status' => 'active',
        ]);
        $this->assertDatabaseHas('admins', [
            'user_id' => $nextAdminUser->id,
            'role' => 'super_admin',
            'account_status' => 'active',
        ]);
        $this->assertSame(1, Admin::query()->where('role', 'super_admin')->where('account_status', 'active')->count());

        $this->actingAs($admin->fresh())->getJson('/api/auth/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('role', 'verification_admin');
        $this->getJson('/api/auth/admin/verifications')->assertOk();
        $this->getJson('/api/auth/admin/admins')->assertForbidden();

        $this->actingAs($nextAdminUser->fresh())->getJson('/api/auth/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('role', 'super_admin');
        $this->getJson('/api/auth/admin/admins')->assertOk();
    }

    public function test_super_admin_can_transfer_role_to_a_deactivated_admin_when_reactivating_it(): void
    {
        $admin = $this->createAdmin('super_admin');
        $nextAdminUser = User::factory()->create();
        $nextAdmin = Admin::query()->create([
            'user_id' => $nextAdminUser->id,
            'role' => 'verification_admin',
            'account_status' => 'deactivated',
        ]);

        $this->actingAs($admin)->patchJson('/api/auth/admin/admins/'.$nextAdmin->id, [
            'role' => 'super_admin',
            'account_status' => 'active',
        ])->assertOk();

        $this->assertDatabaseHas('admins', [
            'user_id' => $admin->id,
            'role' => 'verification_admin',
            'account_status' => 'active',
        ]);
        $this->assertDatabaseHas('admins', [
            'user_id' => $nextAdminUser->id,
            'role' => 'super_admin',
            'account_status' => 'active',
        ]);
    }

    public function test_inactive_admin_and_regular_student_cannot_use_admin_dashboard(): void
    {
        $admin = $this->createAdmin('verification_admin');
        $admin->update(['account_status' => 'deactivated']);

        $this->actingAs($admin)->getJson('/api/auth/admin/dashboard')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/auth/admin/dashboard')->assertUnauthorized();
    }

    public function test_super_admin_store_admin_normalizes_padded_mixed_case_email(): void
    {
        $superAdmin = $this->createAdmin('super_admin');

        $this->actingAs($superAdmin)->postJson('/api/auth/admin/admins', [
            'first_name' => '  Alex  ',
            'last_name' => '  Reyes  ',
            'email' => '  Alex.Reyes@WMSU.EDU.PH  ',
            'password' => 'Pass1234',
            'password_confirmation' => 'Pass1234',
        ])->assertCreated()
            ->assertJsonPath('admin.user.first_name', 'Alex')
            ->assertJsonPath('admin.user.last_name', 'Reyes')
            ->assertJsonPath('admin.user.email', 'alex.reyes@wmsu.edu.ph');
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
}
