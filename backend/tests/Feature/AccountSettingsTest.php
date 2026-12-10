<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use App\Notifications\AdminAlertEmail;
use App\Notifications\TransactionUpdateEmail;
use App\Support\AdminNotifier;
use App\Support\TransactionActivity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccountSettingsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_students_can_update_their_name_year_level_and_section(): void
    {
        $user = User::factory()->create([
            'college' => 'College of Liberal Arts',
            'course' => 'Bachelor of Arts in History',
        ]);

        $this->actingAs($user)->patchJson('/api/auth/profile', [
            'first_name' => '  Ana  ',
            'last_name' => 'Cruz',
            'year_level' => 'Second year',
            'section' => 'BA-2B',
        ])->assertOk()
            ->assertJsonPath('user.first_name', 'Ana')
            ->assertJsonPath('user.section', 'BA-2B');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'first_name' => 'Ana',
            'year_level' => 'Second year',
            'section' => 'BA-2B',
        ]);

        $this->actingAs($user)->patchJson('/api/auth/profile', [
            'first_name' => 'Ana',
            'last_name' => 'Cruz',
            'course' => 'Bachelor of Science in Nursing',
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'College, program, student level, and email changes require an administrator.');

        $this->assertSame('Bachelor of Arts in History', $user->fresh()->course);
    }

    public function test_students_can_manage_email_notification_preferences(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/auth/notification-preferences')
            ->assertOk()
            ->assertJsonPath('preferences.email_transaction_updates', true)
            ->assertJsonPath('preferences.email_unread_message_reminders', true);

        $this->actingAs($user)->patchJson('/api/auth/notification-preferences', [
            'email_transaction_updates' => false,
        ])->assertOk()
            ->assertJsonPath('preferences.email_transaction_updates', false)
            ->assertJsonPath('preferences.email_unread_message_reminders', true);

        $this->assertFalse($user->fresh()->wantsNotification('email_transaction_updates'));

        $this->actingAs($user)->patchJson('/api/auth/notification-preferences', [
            'email_transaction_updates' => 'not-a-boolean',
        ])->assertUnprocessable();
    }

    public function test_admins_manage_admin_review_preferences_instead_of_student_preferences(): void
    {
        $user = User::factory()->create();
        Admin::query()->create([
            'user_id' => $user->id,
            'role' => 'verification_admin',
            'account_status' => 'active',
        ]);

        $this->actingAs($user)->getJson('/api/auth/notification-preferences')
            ->assertOk()
            ->assertJsonPath('preferences.email_admin_marketplace_reports', true)
            ->assertJsonMissingPath('preferences.email_transaction_updates')
            ->assertJsonMissingPath('preferences.email_unread_message_reminders');

        $this->actingAs($user)->patchJson('/api/auth/notification-preferences', [
            'email_admin_marketplace_reports' => false,
        ])->assertOk()
            ->assertJsonPath('preferences.email_admin_marketplace_reports', false)
            ->assertJsonPath('preferences.email_admin_dispute_reviews', true);

        $this->assertFalse($user->fresh()->wantsNotification('email_admin_marketplace_reports'));
    }

    public function test_admin_alert_emails_respect_admin_notification_preferences(): void
    {
        Notification::fake();
        $optedOut = User::factory()->create([
            'notification_preferences' => ['email_admin_marketplace_reports' => false],
        ]);
        Admin::query()->create([
            'user_id' => $optedOut->id,
            'role' => 'verification_admin',
            'account_status' => 'active',
        ]);
        $optedIn = User::factory()->create();
        Admin::query()->create([
            'user_id' => $optedIn->id,
            'role' => 'verification_admin',
            'account_status' => 'active',
        ]);

        AdminNotifier::send(
            'A new marketplace report was submitted and is ready for review.',
            'email_admin_marketplace_reports',
        );

        Notification::assertNotSentTo($optedOut, AdminAlertEmail::class);
        Notification::assertSentTo($optedIn, AdminAlertEmail::class);
    }

    public function test_transaction_update_emails_respect_notification_preferences(): void
    {
        Notification::fake();
        $optedOut = User::factory()->create([
            'notification_preferences' => ['email_transaction_updates' => false],
        ]);
        $optedIn = User::factory()->create();

        TransactionActivity::emailParticipantAfterCommit($optedOut->id, 'An update happened.');
        TransactionActivity::emailParticipantAfterCommit($optedIn->id, 'An update happened.');
        $this->runAfterCommitCallbacks();

        Notification::assertNotSentTo($optedOut, TransactionUpdateEmail::class);
        Notification::assertSentTo($optedIn, TransactionUpdateEmail::class);
    }

    public function test_students_can_review_and_revoke_other_sessions(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $originalToken = $user->remember_token;

        DB::table('sessions')->insert([
            [
                'id' => 'other-session',
                'user_id' => $user->id,
                'ip_address' => '10.0.0.5',
                'user_agent' => 'Mozilla/5.0 (Macintosh) Safari/17',
                'payload' => 'payload',
                'last_activity' => now()->subMinutes(5)->timestamp,
            ],
            [
                'id' => 'someone-else-session',
                'user_id' => $otherUser->id,
                'ip_address' => '10.0.0.6',
                'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/120',
                'payload' => 'payload',
                'last_activity' => now()->timestamp,
            ],
        ]);

        $response = $this->actingAs($user)->getJson('/api/auth/sessions')->assertOk();
        $this->assertContains('other-session', array_column($response->json('sessions'), 'id'));
        $this->assertNotContains('someone-else-session', array_column($response->json('sessions'), 'id'));

        $this->actingAs($user)->deleteJson('/api/auth/sessions/someone-else-session')->assertNotFound();

        $this->actingAs($user)->deleteJson('/api/auth/sessions/other-session')
            ->assertOk()
            ->assertJsonPath('message', 'That device has been signed out.');

        $this->assertDatabaseMissing('sessions', ['id' => 'other-session']);
        $this->assertNotSame($originalToken, $user->fresh()->remember_token);
    }

    public function test_rate_limit_buckets_are_isolated_between_routes(): void
    {
        $user = User::factory()->create();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->actingAs($user)->postJson('/api/auth/reports', [])->assertUnprocessable();
        }

        $this->actingAs($user)->postJson('/api/auth/password', [
            'current_password' => 'not-the-password',
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'The current password is incorrect.');
    }
}
