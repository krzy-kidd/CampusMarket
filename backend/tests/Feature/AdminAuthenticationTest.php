<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Tests\TestCase;

class AdminAuthenticationTest extends TestCase
{
    public function test_admin_with_old_mfa_data_can_sign_in_with_password_and_open_admin_dashboard(): void
    {
        $user = User::factory()->create(['password' => bcrypt('password')]);
        Admin::query()->create([
            'user_id' => $user->id,
            'role' => 'super_admin',
            'account_status' => 'active',
        ])->forceFill([
            'mfa_secret' => 'JBSWY3DPEHPK3PXP',
            'mfa_recovery_codes' => [],
            'mfa_enabled_at' => now(),
        ])->save();
        $this->withHeader('Origin', 'http://localhost:5173');

        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk()->assertJsonPath('user.admin_role', 'super_admin');

        $this->getJson('/api/auth/admin/dashboard')->assertOk();
        $this->postJson('/api/auth/admin/mfa/challenge', ['code' => '000000'])->assertNotFound();
    }

    public function test_security_headers_are_present_and_hsts_is_not_set_over_http(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertHeader('Content-Security-Policy')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            ->assertHeaderMissing('Strict-Transport-Security');

        $this->get('/')->assertRedirect()->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
