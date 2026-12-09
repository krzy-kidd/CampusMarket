<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Tests\TestCase;

class AdminDeactivationSessionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_deactivating_a_student_invalidates_remember_me_sessions(): void
    {
        $superAdmin = $this->createAdmin('super_admin');
        $student = User::factory()->create();
        $student->forceFill(['remember_token' => 'student-remember-token'])->save();

        $this->actingAs($superAdmin)
            ->patchJson('/api/auth/admin/students/'.$student->id, ['account_status' => 'deactivated'])
            ->assertOk();

        $this->assertNotSame('student-remember-token', $student->fresh()->remember_token);
    }

    public function test_deactivating_an_admin_invalidates_remember_me_sessions(): void
    {
        $superAdmin = $this->createAdmin('super_admin');
        $targetAdmin = $this->createAdmin('verification_admin');
        $targetAdmin->forceFill(['remember_token' => 'admin-remember-token'])->save();

        $this->actingAs($superAdmin)
            ->patchJson('/api/auth/admin/admins/'.$targetAdmin->admin->id, ['account_status' => 'deactivated'])
            ->assertOk();

        $this->assertNotSame('admin-remember-token', $targetAdmin->fresh()->remember_token);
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
