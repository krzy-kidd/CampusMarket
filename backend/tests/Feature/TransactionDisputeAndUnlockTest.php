<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\PlatformSetting;
use App\Models\Report;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\AdminAlertEmail;
use App\Notifications\TransactionUpdateEmail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TransactionDisputeAndUnlockTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_buyer_can_accept_or_decline_a_seller_unlock_request(): void
    {
        $buyer = User::factory()->verified()->create();
        $seller = User::factory()->verified()->create();
        $listing = $this->createListing($seller);
        $transactionId = $this->arrangeTransaction($buyer, $seller, $listing);
        $this->runAfterCommitCallbacks();
        Notification::fake();

        PlatformSetting::query()
            ->where('setting_key', 'seller_unlock_response_hours')
            ->update(['setting_value' => '2']);

        $this->actingAs($seller)->postJson('/api/auth/transactions/'.$transactionId.'/unlock-request')
            ->assertOk()
            ->assertJsonPath('transaction.transaction_status', 'meetup_arranged');
        $this->runAfterCommitCallbacks();
        Notification::assertSentTo($buyer, TransactionUpdateEmail::class);
        Notification::assertNotSentTo($seller, TransactionUpdateEmail::class);
        $conversation = Conversation::query()->where('transaction_id', $transactionId)->firstOrFail();
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'sender_id' => $seller->id,
        ]);
        $transaction = Transaction::query()->findOrFail($transactionId);
        $this->assertSame(
            $transaction->seller_unlock_requested_at->copy()->addHours(2)->toDateTimeString(),
            $transaction->buyer_unlock_response_deadline->toDateTimeString(),
        );

        $this->actingAs($buyer)->postJson('/api/auth/transactions/'.$transactionId.'/unlock-response', [
            'decision' => 'decline',
        ])->assertOk()
            ->assertJsonPath('transaction.transaction_status', 'meetup_arranged')
            ->assertJsonPath('transaction.buyer_unlock_response_deadline', null);

        $this->actingAs($seller)->postJson('/api/auth/transactions/'.$transactionId.'/unlock-request')->assertOk();
        $this->markMeetupRemindersSent($transactionId);
        $this->actingAs($buyer)->postJson('/api/auth/transactions/'.$transactionId.'/unlock-response', [
            'decision' => 'accept',
        ])->assertOk()
            ->assertJsonPath('transaction.transaction_status', 'cancelled')
            ->assertJsonPath('transaction.buyer_unlock_response_deadline', null);
        $this->runAfterCommitCallbacks();
        Notification::assertSentTo($seller, TransactionUpdateEmail::class);
        $cancelledTransaction = Transaction::query()->findOrFail($transactionId);
        $this->assertNotNull($cancelledTransaction->cancelled_at);
        $this->assertNull($cancelledTransaction->seller_unlock_requested_at);
        $this->assertNull($cancelledTransaction->buyer_unlock_response_deadline);
        $this->assertNull($cancelledTransaction->meetup_reminder_24h_sent_at);
        $this->assertNull($cancelledTransaction->meetup_reminder_2h_sent_at);

        $this->assertDatabaseHas('listings', [
            'id' => $listing->id,
            'listing_status' => 'available',
        ]);
    }

    public function test_unanswered_unlock_requests_expire_and_release_the_listing(): void
    {
        $buyer = User::factory()->verified()->create();
        $seller = User::factory()->verified()->create();
        $listing = $this->createListing($seller);
        $transactionId = $this->arrangeTransaction($buyer, $seller, $listing);
        $this->actingAs($seller)->postJson('/api/auth/transactions/'.$transactionId.'/unlock-request')->assertOk();
        $this->markMeetupRemindersSent($transactionId);
        Notification::fake();

        $this->travel(25)->hours();
        Artisan::call('transactions:expire-unanswered-unlocks');
        $this->runAfterCommitCallbacks();

        $this->assertDatabaseHas('transactions', [
            'id' => $transactionId,
            'transaction_status' => 'cancelled',
            'seller_unlock_requested_at' => null,
            'buyer_unlock_response_deadline' => null,
            'meetup_reminder_24h_sent_at' => null,
            'meetup_reminder_2h_sent_at' => null,
        ]);
        $this->assertNotNull(Transaction::query()->findOrFail($transactionId)->cancelled_at);
        $this->assertDatabaseHas('listings', [
            'id' => $listing->id,
            'listing_status' => 'available',
        ]);
        $this->assertDatabaseHas('transaction_events', [
            'transaction_id' => $transactionId,
            'event_type' => 'seller_unlock_expired',
        ]);
        foreach ([$buyer, $seller] as $participant) {
            $this->assertDatabaseHas('notifications', [
                'user_id' => $participant->id,
                'notification_type' => 'transaction_update',
                'action_url' => '/transactions/'.$transactionId,
            ]);
            Notification::assertSentTo($participant, TransactionUpdateEmail::class);
        }
    }

    public function test_late_buyer_response_applies_expiry_without_waiting_for_the_scheduler(): void
    {
        $buyer = User::factory()->verified()->create();
        $seller = User::factory()->verified()->create();
        $listing = $this->createListing($seller);
        $transactionId = $this->arrangeTransaction($buyer, $seller, $listing);
        $this->actingAs($seller)->postJson('/api/auth/transactions/'.$transactionId.'/unlock-request')->assertOk();

        $this->travel(25)->hours();
        $this->actingAs($buyer)->postJson('/api/auth/transactions/'.$transactionId.'/unlock-response', [
            'decision' => 'decline',
        ])->assertOk()
            ->assertJsonPath('transaction.transaction_status', 'cancelled');
        $cancelledTransaction = Transaction::query()->findOrFail($transactionId);
        $this->assertNotNull($cancelledTransaction->cancelled_at);
        $this->assertNull($cancelledTransaction->seller_unlock_requested_at);
        $this->assertNull($cancelledTransaction->buyer_unlock_response_deadline);

        $this->assertDatabaseHas('listings', [
            'id' => $listing->id,
            'listing_status' => 'available',
        ]);
        $this->assertDatabaseHas('transaction_events', [
            'transaction_id' => $transactionId,
            'event_type' => 'seller_unlock_expired',
        ]);
    }

    public function test_unanswered_cancellation_requests_expire_and_cancel_the_transaction(): void
    {
        $buyer = User::factory()->verified()->create();
        $seller = User::factory()->verified()->create();
        $listing = $this->createListing($seller);
        $transactionId = $this->createArrangedTransaction($buyer, $seller, $listing);

        $this->actingAs($buyer)->postJson('/api/auth/transactions/'.$transactionId.'/cancel', [
            'cancellation_reason' => 'Plans changed.',
        ])->assertOk()
            ->assertJsonPath('transaction.cancellation_requested_by', $buyer->id);
        Notification::fake();

        $this->travel(2)->hours();
        Artisan::call('transactions:expire-unanswered-cancellations');
        $this->assertDatabaseHas('transactions', [
            'id' => $transactionId,
            'transaction_status' => 'meetup_arranged',
        ]);
        $this->assertNotNull(Transaction::query()->findOrFail($transactionId)->cancellation_requested_at);
        $this->assertDatabaseHas('listings', [
            'id' => $listing->id,
            'listing_status' => 'locked',
        ]);

        $this->travel(23)->hours();
        Artisan::call('transactions:expire-unanswered-cancellations');
        $this->runAfterCommitCallbacks();

        $this->assertDatabaseHas('transactions', [
            'id' => $transactionId,
            'transaction_status' => 'cancelled',
            'cancellation_requested_at' => null,
            'cancellation_requested_by' => null,
        ]);
        $this->assertNotNull(Transaction::query()->findOrFail($transactionId)->cancelled_at);
        $this->assertDatabaseHas('listings', [
            'id' => $listing->id,
            'listing_status' => 'available',
        ]);
        $this->assertDatabaseHas('transaction_events', [
            'transaction_id' => $transactionId,
            'event_type' => 'cancellation_request_expired',
        ]);
        foreach ([$buyer, $seller] as $participant) {
            $this->assertDatabaseHas('notifications', [
                'user_id' => $participant->id,
                'notification_type' => 'transaction_update',
                'action_url' => '/transactions/'.$transactionId,
            ]);
            Notification::assertSentTo($participant, TransactionUpdateEmail::class);
        }
    }

    public function test_late_cancellation_response_applies_expiry_without_waiting_for_the_scheduler(): void
    {
        $buyer = User::factory()->verified()->create();
        $seller = User::factory()->verified()->create();
        $listing = $this->createListing($seller);
        $transactionId = $this->createArrangedTransaction($buyer, $seller, $listing);

        $this->actingAs($buyer)->postJson('/api/auth/transactions/'.$transactionId.'/cancel', [
            'cancellation_reason' => 'Plans changed.',
        ])->assertOk();

        $this->travel(25)->hours();
        $this->actingAs($seller)->postJson('/api/auth/transactions/'.$transactionId.'/cancel-response', [
            'decision' => 'decline',
        ])->assertOk()
            ->assertJsonPath('transaction.transaction_status', 'cancelled');

        $this->assertDatabaseHas('listings', [
            'id' => $listing->id,
            'listing_status' => 'available',
        ]);
        $this->assertDatabaseHas('transaction_events', [
            'transaction_id' => $transactionId,
            'event_type' => 'cancellation_request_expired',
        ]);
    }

    public function test_seller_must_use_unlock_request_instead_of_cancelling_an_arranged_meetup(): void
    {
        $buyer = User::factory()->verified()->create();
        $seller = User::factory()->verified()->create();
        $listing = $this->createListing($seller);
        $transactionId = $this->arrangeTransaction($buyer, $seller, $listing);

        $this->actingAs($seller)->postJson('/api/auth/transactions/'.$transactionId.'/cancel', [
            'cancellation_reason' => 'Plans changed.',
        ])->assertConflict();

        $this->assertDatabaseHas('transactions', [
            'id' => $transactionId,
            'transaction_status' => 'meetup_arranged',
        ]);
    }

    public function test_meetup_reminders_notify_both_participants_once_and_reset_after_rescheduling(): void
    {
        $campusNow = Carbon::parse('2026-12-04 10:00:00', config('campus.meetup_timezone'));
        $this->travelTo($campusNow);
        $buyer = User::factory()->verified()->create();
        $seller = User::factory()->verified()->create();
        $listing = $this->createListing($seller);
        $transactionId = $this->arrangeTransaction($buyer, $seller, $listing, [
            'meetup_date' => $campusNow->copy()->addDay()->toDateString(),
            'meetup_time' => '09:00',
            'meetup_location' => 'Main library entrance',
        ]);

        Artisan::call('transactions:send-meetup-reminders');
        foreach ([$buyer, $seller] as $participant) {
            $this->assertDatabaseHas('notifications', [
                'user_id' => $participant->id,
                'notification_type' => 'transaction_update',
                'message' => 'Your campus meetup is within the next 24 hours. Scheduled for '
                    .$campusNow->copy()->addDay()->toDateString().' at 09:00 at Main library entrance.',
                'action_url' => '/transactions/'.$transactionId,
            ]);
        }
        Artisan::call('transactions:send-meetup-reminders');
        $this->assertSame(2, DB::table('notifications')
            ->where('message', 'like', 'Your campus meetup is within the next 24 hours.%')
            ->count());

        $this->travel(22)->hours();
        Artisan::call('transactions:send-meetup-reminders');
        foreach ([$buyer, $seller] as $participant) {
            $this->assertDatabaseHas('notifications', [
                'user_id' => $participant->id,
                'notification_type' => 'transaction_update',
                'message' => 'Your campus meetup is within the next 2 hours. Scheduled for '
                    .$campusNow->copy()->addDay()->toDateString().' at 09:00 at Main library entrance.',
                'action_url' => '/transactions/'.$transactionId,
            ]);
        }
        Artisan::call('transactions:send-meetup-reminders');
        $this->assertSame(2, DB::table('notifications')
            ->where('message', 'like', 'Your campus meetup is within the next 2 hours.%')
            ->count());

        $this->actingAs($seller)->postJson('/api/auth/transactions/'.$transactionId.'/meetup', [
            'meetup_date' => now()->addDays(2)->toDateString(),
            'meetup_time' => '10:00',
            'meetup_location' => 'Main library entrance',
        ])->assertOk();
        $this->assertDatabaseHas('transactions', [
            'id' => $transactionId,
            'meetup_reminder_24h_sent_at' => null,
            'meetup_reminder_2h_sent_at' => null,
            'buyer_meetup_confirmed_at' => null,
        ]);
    }

    public function test_participant_can_dispute_and_sub_admin_can_resume_the_transaction(): void
    {
        $buyer = User::factory()->verified()->create();
        $seller = User::factory()->verified()->create();
        $adminUser = User::factory()->verified()->create();
        $admin = Admin::query()->create([
            'user_id' => $adminUser->id,
            'role' => 'verification_admin',
            'account_status' => 'active',
        ]);
        $admin = $admin->user;
        $unrelatedStudent = User::factory()->verified()->create();
        $listing = $this->createListing($seller);
        $transactionId = $this->arrangeTransaction($buyer, $seller, $listing);
        $this->markMeetupRemindersSent($transactionId);
        Storage::fake('local');
        $this->runAfterCommitCallbacks();
        Notification::fake();

        $this->actingAs($buyer)->postJson('/api/auth/transactions/'.$transactionId.'/dispute', [
            'reason' => 'Item does not match',
            'description' => 'The item condition is different from what we agreed on.',
            'evidence' => UploadedFile::fake()->createWithContent('invalid.txt', 'Not an accepted evidence format.'),
        ])->assertUnprocessable()->assertJsonValidationErrors('evidence');
        $this->assertDatabaseCount('reports', 0);

        $this->actingAs($buyer)->postJson('/api/auth/transactions/'.$transactionId.'/dispute', [
            'reason' => 'Item does not match',
            'description' => 'The item condition is different from what we agreed on.',
            'evidence' => UploadedFile::fake()->createWithContent('meetup-evidence.pdf', '%PDF-1.4 private dispute evidence'),
        ])->assertOk()
            ->assertJsonPath('transaction.transaction_status', 'disputed')
            ->assertJsonPath('transaction.dispute.report_status', 'pending')
            ->assertJsonPath('transaction.dispute.has_evidence', true);
        $disputedTransaction = Transaction::query()->findOrFail($transactionId);
        $this->assertNotNull($disputedTransaction->disputed_at);
        $this->assertNull($disputedTransaction->seller_unlock_requested_at);
        $this->assertNull($disputedTransaction->buyer_unlock_response_deadline);
        $this->assertNull($disputedTransaction->meetup_reminder_24h_sent_at);
        $this->assertNull($disputedTransaction->meetup_reminder_2h_sent_at);
        $this->runAfterCommitCallbacks();
        Notification::assertSentTo($admin, AdminAlertEmail::class);
        Notification::assertSentTo($seller, TransactionUpdateEmail::class);
        Notification::assertNotSentTo($buyer, TransactionUpdateEmail::class);

        $report = Report::query()->where('transaction_id', $transactionId)->firstOrFail();
        $this->actingAs($admin)->getJson('/api/auth/admin/disputes')
            ->assertOk()
            ->assertJsonPath('data.0.id', $report->id);
        $this->getJson('/api/auth/admin/reports')->assertOk()->assertJsonCount(0, 'data');
        Storage::disk('local')->assertExists($report->evidence_path);
        $this->actingAs($seller)->get('/api/auth/transactions/'.$transactionId.'/dispute/evidence')->assertOk();
        $this->actingAs($buyer)->get('/api/auth/reports/'.$report->id.'/evidence')->assertOk();
        $this->actingAs($unrelatedStudent)->get('/api/auth/transactions/'.$transactionId.'/dispute/evidence')->assertNotFound();
        $this->actingAs($admin)->get('/api/auth/admin/reports/'.$report->id.'/evidence')->assertOk();
        $this->assertSame($seller->id, $report->reported_user_id);
        $conversation = Conversation::query()->where('transaction_id', $transactionId)->firstOrFail();
        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'sender_id' => $buyer->id,
            'message_text' => 'A participant reported a problem. The transaction is paused for administrator review.',
        ]);

        $this->actingAs($admin)->patchJson('/api/auth/admin/reports/'.$report->id, [
            'report_status' => 'resolved',
            'transaction_resolution' => 'resume',
            'resolution_notes' => 'The participants can continue the meetup arrangement.',
        ])->assertOk()->assertJsonPath('report.report_status', 'resolved');
        $this->runAfterCommitCallbacks();
        Notification::assertSentTo($buyer, TransactionUpdateEmail::class);

        $this->assertDatabaseHas('transactions', [
            'id' => $transactionId,
            'transaction_status' => 'meetup_arranged',
        ]);
        $this->assertDatabaseHas('listings', [
            'id' => $listing->id,
            'listing_status' => 'locked',
        ]);
        $this->assertDatabaseHas('transaction_events', [
            'transaction_id' => $transactionId,
            'event_type' => 'dispute_resumed',
        ]);
        foreach ([$buyer, $seller] as $participant) {
            $this->assertDatabaseHas('notifications', [
                'user_id' => $participant->id,
                'notification_type' => 'transaction_update',
                'action_url' => '/transactions/'.$transactionId,
            ]);
        }
    }

    public function test_super_admin_can_cancel_a_disputed_transaction_and_release_its_listing(): void
    {
        $buyer = User::factory()->verified()->create();
        $seller = User::factory()->verified()->create();
        $admin = $this->createSuperAdmin();
        $listing = $this->createListing($seller);
        $transactionId = $this->arrangeTransaction($buyer, $seller, $listing);
        $this->actingAs($seller)->postJson('/api/auth/transactions/'.$transactionId.'/dispute', [
            'reason' => 'Unable to complete meetup',
            'description' => 'The other participant did not attend the agreed meetup.',
        ])->assertOk();
        $report = Report::query()->where('transaction_id', $transactionId)->firstOrFail();

        $this->actingAs($admin)->patchJson('/api/auth/admin/reports/'.$report->id, [
            'report_status' => 'resolved',
            'transaction_resolution' => 'cancel',
            'resolution_notes' => 'The transaction will not continue.',
        ])->assertOk();

        $this->assertDatabaseHas('transactions', [
            'id' => $transactionId,
            'transaction_status' => 'cancelled',
        ]);
        $this->assertNotNull(Transaction::query()->findOrFail($transactionId)->cancelled_at);
        $this->assertDatabaseHas('listings', [
            'id' => $listing->id,
            'listing_status' => 'available',
        ]);
        foreach ([$buyer, $seller] as $participant) {
            $this->assertDatabaseHas('notifications', [
                'user_id' => $participant->id,
                'notification_type' => 'transaction_update',
                'action_url' => '/transactions/'.$transactionId,
            ]);
        }
    }

    public function test_super_admin_can_update_the_unlock_response_window_within_limits(): void
    {
        $admin = $this->createSuperAdmin();

        $this->actingAs($admin)->getJson('/api/auth/admin/platform-settings')
            ->assertOk()
            ->assertJsonPath('platform_settings.seller_unlock_response_hours', 24)
            ->assertJsonPath('platform_settings.cancellation_response_hours', 24);
        $this->patchJson('/api/auth/admin/platform-settings', [
            'seller_unlock_response_hours' => 48,
            'cancellation_response_hours' => 12,
        ])->assertOk()
            ->assertJsonPath('platform_settings.seller_unlock_response_hours', 48)
            ->assertJsonPath('platform_settings.cancellation_response_hours', 12);
        $this->patchJson('/api/auth/admin/platform-settings', [
            'seller_unlock_response_hours' => 0,
            'cancellation_response_hours' => 0,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['seller_unlock_response_hours', 'cancellation_response_hours']);
    }

    private function arrangeTransaction(User $buyer, User $seller, Listing $listing, ?array $meetup = null): int
    {
        $conversation = Conversation::query()->create([
            'listing_id' => $listing->id,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
        ]);
        $transactionId = $this->actingAs($buyer)
            ->postJson('/api/auth/conversations/'.$conversation->id.'/transactions')
            ->assertCreated()
            ->json('transaction.id');
        $meetup ??= [
            'meetup_date' => now()->addDay()->toDateString(),
            'meetup_time' => '12:00',
            'meetup_location' => 'Main library entrance',
        ];
        $this->actingAs($seller)->postJson('/api/auth/transactions/'.$transactionId.'/meetup', $meetup)->assertOk();
        $this->actingAs($buyer)->postJson('/api/auth/transactions/'.$transactionId.'/meetup', $meetup)->assertOk();

        return $transactionId;
    }

    private function markMeetupRemindersSent(int $transactionId): void
    {
        Transaction::query()->findOrFail($transactionId)->forceFill([
            'meetup_reminder_24h_sent_at' => now(),
            'meetup_reminder_2h_sent_at' => now(),
        ])->save();
    }

    private function createArrangedTransaction(User $buyer, User $seller, Listing $listing): int
    {
        $transaction = Transaction::query()->create([
            'listing_id' => $listing->id,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'agreed_price' => $listing->price,
            'transaction_status' => 'pending_agreement',
        ]);
        $transaction->update([
            'meetup_date' => now()->addDay()->toDateString(),
            'meetup_time' => '12:00:00',
            'meetup_location' => 'Main library entrance',
            'buyer_meetup_confirmed_at' => now(),
            'seller_meetup_confirmed_at' => now(),
            'transaction_status' => 'meetup_arranged',
        ]);
        $listing->update(['listing_status' => 'locked']);

        return (int) $transaction->id;
    }

    private function createListing(User $seller): Listing
    {
        $category = Category::query()->create(['category_name' => 'Textbooks']);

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

    private function createSuperAdmin(): User
    {
        $user = User::factory()->verified()->create();
        Admin::query()->create([
            'user_id' => $user->id,
            'role' => 'super_admin',
            'account_status' => 'active',
        ]);

        return $user;
    }
}
