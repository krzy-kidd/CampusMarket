<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use App\Notifications\AdminNoticeEmail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminNoticeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_super_admin_can_send_a_notice_to_a_student(): void
    {
        Notification::fake();
        $admin = $this->createAdmin('super_admin');
        $student = User::factory()->create();

        $this->actingAs($admin)
            ->postJson('/api/auth/admin/notices', [
                'recipient_id' => $student->id,
                'subject' => 'Library meetup reminder',
                'body' => 'Please meet at the Main Library entrance at 3 PM.',
            ])
            ->assertCreated()
            ->assertJsonPath('notice.subject', 'Library meetup reminder')
            ->assertJsonPath('notice.recipient.id', $student->id);

        $this->assertDatabaseHas('admin_notices', [
            'sender_id' => $admin->id,
            'recipient_id' => $student->id,
            'subject' => 'Library meetup reminder',
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $student->id,
            'notification_type' => 'admin_notice',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admin_notice_sent',
            'target_id' => $student->id,
        ]);
        Notification::assertSentTo($student, AdminNoticeEmail::class);
    }

    public function test_sub_admin_can_notice_students_but_not_administrators(): void
    {
        Notification::fake();
        $subAdmin = $this->createAdmin('verification_admin');
        $student = User::factory()->create();
        $otherAdmin = $this->createAdmin('verification_admin');

        $this->actingAs($subAdmin)
            ->postJson('/api/auth/admin/notices', [
                'recipient_id' => $student->id,
                'subject' => 'COR follow-up',
                'body' => 'Please resubmit a clearer copy of your COR.',
            ])
            ->assertCreated();

        $this->actingAs($subAdmin)
            ->postJson('/api/auth/admin/notices', [
                'recipient_id' => $otherAdmin->id,
                'subject' => 'Admin note',
                'body' => 'This should be rejected.',
            ])
            ->assertForbidden();
    }

    public function test_notices_cannot_target_yourself_or_inactive_accounts(): void
    {
        Notification::fake();
        $admin = $this->createAdmin('super_admin');
        $inactiveStudent = User::factory()->create(['account_status' => 'deactivated']);

        $this->actingAs($admin)
            ->postJson('/api/auth/admin/notices', [
                'recipient_id' => $admin->id,
                'subject' => 'Self notice',
                'body' => 'This should be rejected.',
            ])
            ->assertUnprocessable();

        $this->actingAs($admin)
            ->postJson('/api/auth/admin/notices', [
                'recipient_id' => $inactiveStudent->id,
                'subject' => 'Inactive notice',
                'body' => 'This should be rejected.',
            ])
            ->assertUnprocessable();
    }

    public function test_recipient_search_separates_students_and_administrators(): void
    {
        $superAdmin = $this->createAdmin('super_admin');
        $subAdmin = $this->createAdmin('verification_admin');
        $student = User::factory()->create(['first_name' => 'Searchable', 'last_name' => 'Student']);
        $adminTarget = $this->createAdmin('verification_admin');

        $this->actingAs($superAdmin)
            ->getJson('/api/auth/admin/notice-recipients?search=Searchable')
            ->assertOk()
            ->assertJsonPath('scope', 'student')
            ->assertJsonFragment(['email' => $student->email]);

        $this->actingAs($superAdmin)
            ->getJson('/api/auth/admin/notice-recipients?role=admin')
            ->assertOk()
            ->assertJsonPath('scope', 'admin')
            ->assertJsonFragment(['email' => $adminTarget->email])
            ->assertJsonMissing(['email' => $student->email]);

        $this->actingAs($subAdmin)
            ->getJson('/api/auth/admin/notice-recipients?role=admin')
            ->assertOk()
            ->assertJsonPath('scope', 'student')
            ->assertJsonFragment(['email' => $student->email])
            ->assertJsonMissing(['email' => $adminTarget->email])
            ->assertJsonMissing(['email' => $superAdmin->email]);
    }

    public function test_sub_admin_only_sees_notices_they_sent(): void
    {
        Notification::fake();
        $superAdmin = $this->createAdmin('super_admin');
        $subAdmin = $this->createAdmin('verification_admin');
        $student = User::factory()->create();

        $this->actingAs($superAdmin)
            ->postJson('/api/auth/admin/notices', [
                'recipient_id' => $student->id,
                'subject' => 'From the Super Admin',
                'body' => 'Visible to everyone with admin access.',
            ])
            ->assertCreated();

        $this->actingAs($subAdmin)
            ->postJson('/api/auth/admin/notices', [
                'recipient_id' => $student->id,
                'subject' => 'From the sub admin',
                'body' => 'Visible only to its sender.',
            ])
            ->assertCreated();

        $this->actingAs($subAdmin)
            ->getJson('/api/auth/admin/notices')
            ->assertOk()
            ->assertJsonCount(1, 'notices')
            ->assertJsonPath('notices.0.subject', 'From the sub admin');

        $this->actingAs($superAdmin)
            ->getJson('/api/auth/admin/notices')
            ->assertOk()
            ->assertJsonCount(2, 'notices');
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
