<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SingleDeviceSessionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_students_can_enable_and_disable_single_device_sign_in(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson('/api/auth/sessions/settings', ['single_device_session' => true])
            ->assertOk()
            ->assertJsonPath('single_device_session', true);

        $this->assertTrue($user->fresh()->single_device_session);

        $this->actingAs($user)
            ->patchJson('/api/auth/sessions/settings', ['single_device_session' => false])
            ->assertOk()
            ->assertJsonPath('single_device_session', false);

        $this->assertFalse($user->fresh()->single_device_session);
    }

    public function test_enabling_single_device_sign_in_ends_other_sessions(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        $originalToken = $user->remember_token;

        DB::table('sessions')->insert([
            'id' => 'other-session',
            'user_id' => $user->id,
            'ip_address' => '10.0.0.5',
            'user_agent' => 'Mozilla/5.0 (Macintosh) Safari/17',
            'payload' => 'payload',
            'last_activity' => now()->subMinutes(5)->timestamp,
        ]);

        $this->actingAs($user)
            ->patchJson('/api/auth/sessions/settings', ['single_device_session' => true])
            ->assertOk()
            ->assertJsonPath('message', 'Only one active device is allowed. Your other devices were signed out.');

        $this->assertDatabaseMissing('sessions', ['id' => 'other-session']);
        $this->assertNotSame($originalToken, $user->fresh()->remember_token);
    }

    public function test_single_device_sign_in_cannot_be_enabled_without_database_sessions(): void
    {
        config(['session.driver' => 'file']);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patchJson('/api/auth/sessions/settings', ['single_device_session' => true])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Only-one-device sign-in requires database-backed sessions.');

        $this->assertFalse($user->fresh()->single_device_session);
    }

    public function test_login_is_blocked_when_the_account_is_active_on_another_device(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create([
            'email' => 'locked@wmsu.edu.ph',
            'password' => Hash::make('Password2026'),
            'single_device_session' => true,
        ]);

        DB::table('sessions')->insert([
            'id' => 'active-elsewhere',
            'user_id' => $user->id,
            'ip_address' => '10.0.0.5',
            'user_agent' => 'Mozilla/5.0 (Macintosh) Safari/17',
            'payload' => 'payload',
            'last_activity' => now()->timestamp,
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'locked@wmsu.edu.ph',
            'password' => 'Password2026',
        ])->assertStatus(409)
            ->assertJsonPath(
                'message',
                'This account is already signed in on another device. Sign out there first, or reset your password if you no longer have access to that device.',
            );

        $this->assertGuest('web');
        $this->assertDatabaseHas('sessions', ['id' => 'active-elsewhere']);
    }

    public function test_login_is_allowed_when_the_other_session_has_expired(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create([
            'email' => 'expired@wmsu.edu.ph',
            'password' => Hash::make('Password2026'),
            'single_device_session' => true,
        ]);

        DB::table('sessions')->insert([
            'id' => 'stale-session',
            'user_id' => $user->id,
            'ip_address' => '10.0.0.5',
            'user_agent' => 'Mozilla/5.0 (Macintosh) Safari/17',
            'payload' => 'payload',
            'last_activity' => now()->subMinutes((int) config('campus.single_device_activity_minutes') + 1)->timestamp,
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'expired@wmsu.edu.ph',
            'password' => 'Password2026',
        ])->assertOk()->assertJsonPath('user.id', $user->id);
    }

    public function test_login_is_blocked_while_the_other_session_is_recently_active(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create([
            'email' => 'recent@wmsu.edu.ph',
            'password' => Hash::make('Password2026'),
            'single_device_session' => true,
        ]);

        DB::table('sessions')->insert([
            'id' => 'recent-session',
            'user_id' => $user->id,
            'ip_address' => '10.0.0.5',
            'user_agent' => 'Mozilla/5.0 (Macintosh) Safari/17',
            'payload' => 'payload',
            'last_activity' => now()->subMinute()->timestamp,
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'recent@wmsu.edu.ph',
            'password' => 'Password2026',
        ])->assertStatus(409);
    }

    public function test_session_heartbeat_requires_authentication(): void
    {
        $this->getJson('/api/auth/sessions/heartbeat')->assertUnauthorized();

        $this->actingAs(User::factory()->create())
            ->getJson('/api/auth/sessions/heartbeat')
            ->assertOk();
    }

    public function test_login_is_allowed_on_multiple_devices_when_the_setting_is_off(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create([
            'email' => 'multi@wmsu.edu.ph',
            'password' => Hash::make('Password2026'),
            'single_device_session' => false,
        ]);

        DB::table('sessions')->insert([
            'id' => 'other-device',
            'user_id' => $user->id,
            'ip_address' => '10.0.0.5',
            'user_agent' => 'Mozilla/5.0 (Macintosh) Safari/17',
            'payload' => 'payload',
            'last_activity' => now()->timestamp,
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'multi@wmsu.edu.ph',
            'password' => 'Password2026',
        ])->assertOk()->assertJsonPath('user.id', $user->id);
    }
}
