<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Admin;
use App\Models\User;
use App\Models\Verification;
use App\Models\VerificationAttempt;
use App\Notifications\AdminAlertEmail;
use App\Notifications\EmailVerificationOtp;
use App\Notifications\VerificationReviewed;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AuthenticationAndVerificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_unauthenticated_api_requests_return_json_without_an_accept_header(): void
    {
        $this->get('/api/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_login_and_registration_do_not_fail_without_a_session_store(): void
    {
        Notification::fake();
        User::factory()->create(['email' => 'sessionless@wmsu.edu.ph']);

        // A non-stateful origin gets no session middleware (Sanctum only adds
        // it for configured stateful domains), so session() must be guarded.
        $this->withHeader('Origin', 'http://127.0.0.1:9999');

        $this->postJson('/api/auth/login', [
            'email' => 'sessionless@wmsu.edu.ph',
            'password' => 'password',
        ])->assertOk()
            ->assertJsonPath('user.email', 'sessionless@wmsu.edu.ph');

        $this->postJson('/api/auth/register', $this->registrationData('sessionless-register@wmsu.edu.ph'))
            ->assertCreated()
            ->assertJsonPath('user.email', 'sessionless-register@wmsu.edu.ph');
    }

    public function test_authenticated_user_payload_includes_the_registration_details_for_account_view(): void
    {
        $user = User::factory()->create([
            'college' => 'College of Liberal Arts',
            'course' => 'Bachelor of Arts in History',
            'year_level' => 'First year',
            'section' => 'HIST-1A',
        ]);

        $this->actingAs($user)->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.college', 'College of Liberal Arts')
            ->assertJsonPath('user.course', 'Bachelor of Arts in History')
            ->assertJsonPath('user.student_level', 'undergraduate')
            ->assertJsonPath('user.year_level', 'First year')
            ->assertJsonPath('user.section', 'HIST-1A');
    }

    public function test_registration_sends_an_otp_that_verifies_the_email(): void
    {
        Notification::fake();
        $this->configureGmailMail();

        $this->postJson('/api/auth/register', $this->registrationData('student@gmail.com'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $response = $this->postJson('/api/auth/register', array_merge(
            $this->registrationData('ty202600123@wmsu.edu.ph'),
            ['password' => 'Pass2026', 'password_confirmation' => 'Pass2026'],
        ));

        $response->assertCreated()
            ->assertJsonPath('user.email', 'ty202600123@wmsu.edu.ph')
            ->assertJsonPath('user.email_verified', false)
            ->assertJsonPath('verification_email_sent', true);

        $user = User::query()->where('email', 'ty202600123@wmsu.edu.ph')->firstOrFail();
        $code = null;
        Notification::assertSentTo($user, EmailVerificationOtp::class, function (EmailVerificationOtp $notification) use (&$code): bool {
            $code = $notification->code;

            return preg_match('/\A\d{6}\z/', $code) === 1;
        });

        $this->assertIsString($code);

        $this->postJson('/api/auth/email/verify-code', ['code' => $code])
            ->assertOk();
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_local_email_verification_shortcut_is_unavailable(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);

        config(['app.env' => 'production']);
        $this->actingAs($user)
            ->postJson('/api/auth/email/verify-local')
            ->assertNotFound();
        $this->assertNull($user->fresh()->email_verified_at);

        config(['app.env' => 'local']);

        $this->postJson('/api/auth/email/verify-local')
            ->assertNotFound();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_registration_does_not_require_a_student_id_number(): void
    {
        Notification::fake();

        $this->postJson('/api/auth/register', $this->registrationData('student.name@wmsu.edu.ph'))
            ->assertCreated();

        $this->assertDatabaseHas('users', [
            'email' => 'student.name@wmsu.edu.ph',
        ]);
    }

    public function test_academic_catalog_lists_all_seventeen_colleges_and_public_course_options(): void
    {
        $response = $this->getJson('/api/academic-catalog')->assertOk();

        $this->assertCount(17, $response->json('colleges'));
        $this->assertSame(
            'phased_out',
            collect($response->json('colleges'))
                ->firstWhere('college_name', 'College of Agriculture')['programs'][3]['status'],
        );
    }

    public function test_registration_checks_course_college_and_year_level_against_catalog(): void
    {
        $payload = array_merge($this->registrationData('wrong-course@wmsu.edu.ph'), [
            'course' => 'Bachelor of Science in Nursing',
        ]);
        $this->postJson('/api/auth/register', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('course');

        $payload = array_merge($this->registrationData('wrong-year@wmsu.edu.ph'), [
            'college' => 'College of Asian and Islamic Studies',
            'course' => 'Diploma in Arabic Language',
            'year_level' => 'Third year',
        ]);
        $this->postJson('/api/auth/register', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('year_level');
    }

    public function test_registration_does_not_require_a_numeric_wmsu_email_username(): void
    {
        Notification::fake();

        $this->postJson('/api/auth/register', $this->registrationData('new.student@wmsu.edu.ph'))
            ->assertCreated();
    }

    public function test_registration_password_requires_letters_numbers_and_a_reasonable_length(): void
    {
        Notification::fake();

        $this->postJson('/api/auth/register', array_merge(
            $this->registrationData('short@wmsu.edu.ph'),
            ['password' => 'Pass202', 'password_confirmation' => 'Pass202'],
        ))->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->postJson('/api/auth/register', array_merge(
            $this->registrationData('letters@wmsu.edu.ph'),
            ['password' => 'OnlyLetters', 'password_confirmation' => 'OnlyLetters'],
        ))->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->postJson('/api/auth/register', array_merge(
            $this->registrationData('too-long@wmsu.edu.ph'),
            ['password' => str_repeat('Aa1', 86), 'password_confirmation' => str_repeat('Aa1', 86)],
        ))->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->postJson('/api/auth/register', array_merge(
            $this->registrationData('symbols@wmsu.edu.ph'),
            ['password' => 'Pass202!', 'password_confirmation' => 'Pass202!'],
        ))->assertCreated();
    }

    public function test_login_me_logout_and_password_reset_use_session_authentication(): void
    {
        Mail::fake();
        $user = User::factory()->create([
            'email' => 'student@wmsu.edu.ph',
            'password' => Hash::make('OldPassword2026'),
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'STUDENT@WMSU.EDU.PH',
            'password' => 'OldPassword2026',
        ])->assertOk()->assertJsonPath('user.id', $user->id);

        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('user.email', $user->email);
        $this->postJson('/api/auth/logout')->assertOk();
        $this->assertGuest('web');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/auth/me')->assertUnauthorized();

        $token = Password::createToken($user);

        $this->postJson('/api/auth/reset-password', [
            'email' => strtoupper($user->email),
            'token' => $token,
            'password' => 'Reset123',
            'password_confirmation' => 'Reset123',
        ])->assertOk();

        $this->assertTrue(Hash::check('Reset123', $user->fresh()->password));
    }

    public function test_login_can_remember_the_session(): void
    {
        $user = User::factory()->create([
            'email' => 'remember@wmsu.edu.ph',
            'password' => Hash::make('Remember2026'),
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'remember@wmsu.edu.ph',
            'password' => 'Remember2026',
            'remember' => true,
        ])->assertOk();

        $response->assertCookie($this->app['auth']->guard('web')->getRecallerName());
        $this->assertNotNull($user->fresh()->remember_token);
    }

    public function test_login_attempts_are_throttled_per_email_and_ip(): void
    {
        User::factory()->create([
            'email' => 'throttled@wmsu.edu.ph',
            'password' => Hash::make('CorrectPassword2026'),
        ]);

        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this->postJson('/api/auth/login', [
                'email' => 'throttled@wmsu.edu.ph',
                'password' => 'WrongPassword2026',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/auth/login', [
            'email' => 'throttled@wmsu.edu.ph',
            'password' => 'CorrectPassword2026',
        ])->assertTooManyRequests();

        $otherUser = User::factory()->create([
            'email' => 'other@wmsu.edu.ph',
            'password' => Hash::make('CorrectPassword2026'),
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'other@wmsu.edu.ph',
            'password' => 'CorrectPassword2026',
        ])->assertOk()->assertJsonPath('user.id', $otherUser->id);
    }

    public function test_signed_in_users_can_change_their_password_and_other_sessions_are_revoked(): void
    {
        $user = User::factory()->create(['password' => Hash::make('OldPassword2026')]);

        DB::table('sessions')->insert([
            'id' => 'other-device-session',
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => 'payload',
            'last_activity' => now()->timestamp,
        ]);

        $this->postJson('/api/auth/password', [
            'current_password' => 'OldPassword2026',
            'password' => 'NewPassword2026',
            'password_confirmation' => 'NewPassword2026',
        ])->assertUnauthorized();

        $this->actingAs($user)->postJson('/api/auth/password', [
            'current_password' => 'WrongPassword2026',
            'password' => 'NewPassword2026',
            'password_confirmation' => 'NewPassword2026',
        ])->assertUnprocessable()->assertJsonPath('message', 'The current password is incorrect.');

        $this->actingAs($user)->postJson('/api/auth/password', [
            'current_password' => 'OldPassword2026',
            'password' => 'NewPassword2026',
            'password_confirmation' => 'NewPassword2026',
        ])->assertOk();

        $this->assertTrue(Hash::check('NewPassword2026', $user->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'other-device-session']);
    }

    public function test_verification_code_is_not_queued_when_gmail_app_password_is_missing(): void
    {
        Notification::fake();
        $this->configureGmailMail('');
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->postJson('/api/auth/email/verification-code')
            ->assertServiceUnavailable()
            ->assertJsonPath('message', 'Email delivery is not configured. Set up SMTP in the backend environment before requesting a code.');

        Notification::assertNothingSent();
        $this->assertNull($user->fresh()->email_verification_code_hash);
    }

    public function test_verification_code_is_emailed_and_only_its_hash_is_stored(): void
    {
        Notification::fake();
        $this->configureGmailMail();
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->postJson('/api/auth/email/verification-code')
            ->assertOk()
            ->assertJsonPath('message', 'A new 6-digit verification code has been sent to your WMSU email address.');

        $code = null;
        Notification::assertSentTo($user, EmailVerificationOtp::class, function (EmailVerificationOtp $notification) use (&$code): bool {
            $code = $notification->code;

            return preg_match('/\A\d{6}\z/', $code) === 1;
        });

        $this->assertNotNull($code);
        $this->assertTrue(Hash::check($code, $user->fresh()->email_verification_code_hash));
        $this->assertNotNull($user->fresh()->email_verification_code_expires_at);
    }

    public function test_cor_requires_a_current_academic_year_and_uploads_to_private_storage(): void
    {
        Storage::fake('local');
        Notification::fake();
        $user = User::factory()->create();
        $adminUser = User::factory()->create();
        Admin::query()->create([
            'user_id' => $adminUser->id,
            'role' => 'verification_admin',
            'account_status' => 'active',
        ]);

        $this->actingAs($user)->postJson('/api/auth/verification/cor', [
            'cor' => UploadedFile::fake()->create('cor.pdf', 100, 'application/pdf'),
        ])->assertConflict();

        $this->createCurrentAcademicYear();

        $response = $this->actingAs($user)->postJson('/api/auth/verification/cor', [
            'cor' => UploadedFile::fake()->create('cor.pdf', 100, 'application/pdf'),
        ]);

        $response->assertCreated()
            ->assertJsonPath('attempt.submission_status', 'pending')
            ->assertJsonMissingPath('attempt.cor_file_path');

        $attempt = VerificationAttempt::query()->firstOrFail();
        $this->assertStringStartsWith('cor/', $attempt->cor_file_path);
        Storage::disk('local')->assertExists($attempt->cor_file_path);
        Notification::assertSentTo($adminUser, AdminAlertEmail::class);
        Notification::assertNotSentTo($user, AdminAlertEmail::class);

        $this->getJson('/api/auth/verification-attempts/'.$attempt->id.'/file')
            ->assertOk()
            ->assertHeader('cache-control', 'no-store, private');

        $this->actingAs(User::factory()->create())
            ->getJson('/api/auth/verification-attempts/'.$attempt->id.'/file')
            ->assertForbidden();
    }

    public function test_admin_review_preserves_rejected_attempts_and_approvals_are_year_specific(): void
    {
        Storage::fake('local');
        Notification::fake();

        $year = $this->createCurrentAcademicYear();
        $student = User::factory()->create();
        $adminUser = User::factory()->create();
        Admin::query()->create([
            'user_id' => $adminUser->id,
            'role' => 'verification_admin',
            'account_status' => 'active',
        ]);

        $this->actingAs($student)->postJson('/api/auth/verification/cor', [
            'cor' => UploadedFile::fake()->create('first.pdf', 100, 'application/pdf'),
        ])->assertCreated();

        $verification = Verification::query()->firstOrFail();
        $firstAttempt = VerificationAttempt::query()->firstOrFail();

        $this->actingAs(User::factory()->create())
            ->postJson("/api/auth/admin/verifications/{$verification->id}/attempts/{$firstAttempt->id}/review", [
                'decision' => 'approved',
            ])->assertForbidden();

        $this->actingAs($adminUser)->postJson(
            "/api/auth/admin/verifications/{$verification->id}/attempts/{$firstAttempt->id}/review",
            ['decision' => 'rejected', 'admin_notes' => 'Please upload a readable copy.'],
        )->assertOk();

        $this->assertDatabaseHas('verification_attempts', [
            'id' => $firstAttempt->id,
            'submission_status' => 'rejected',
            'admin_notes' => 'Please upload a readable copy.',
        ]);
        Storage::disk('local')->assertExists($firstAttempt->cor_file_path);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $student->id,
            'notification_type' => 'cor_verification_reviewed',
            'action_url' => '/account',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'cor_verification_rejected',
            'target_id' => $firstAttempt->id,
        ]);
        Notification::assertSentTo($student, VerificationReviewed::class);

        $this->actingAs($student)->postJson('/api/auth/verification/cor', [
            'cor' => UploadedFile::fake()->create('second.pdf', 100, 'application/pdf'),
        ])->assertCreated();

        $secondAttempt = VerificationAttempt::query()->where('attempt_number', 2)->firstOrFail();
        $this->actingAs($adminUser)->postJson(
            "/api/auth/admin/verifications/{$verification->id}/attempts/{$secondAttempt->id}/review",
            ['decision' => 'approved'],
        )->assertOk();

        $this->assertTrue($student->fresh()->isVerifiedForCurrentAcademicYear());
        $this->assertDatabaseCount('verification_attempts', 2);

        $nextYear = AcademicYear::query()->create([
            'academic_year' => '2026-2027',
            'start_date' => '2026-07-01',
            'end_date' => '2027-06-30',
            'is_current' => false,
        ]);
        $year->update(['is_current' => false]);
        $nextYear->update(['is_current' => true]);

        $this->assertFalse($student->fresh()->isVerifiedForCurrentAcademicYear());
    }

    public function test_cor_upload_rejects_unsupported_file_types(): void
    {
        Storage::fake('local');
        $this->createCurrentAcademicYear();
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/auth/verification/cor', [
            'cor' => UploadedFile::fake()->create('malware.exe', 10, 'application/x-msdownload'),
        ])->assertUnprocessable()->assertJsonValidationErrors('cor');
    }

    public function test_cor_submission_requires_a_verified_email(): void
    {
        Storage::fake('local');
        $this->createCurrentAcademicYear();
        $unverifiedUser = User::factory()->unverified()->create();

        $this->actingAs($unverifiedUser, 'web')->postJson('/api/auth/verification/cor', [
            'cor' => UploadedFile::fake()->create('cor.pdf', 100, 'application/pdf'),
        ])->assertForbidden();
    }

    public function test_cor_upload_respects_the_configured_size_limit(): void
    {
        Storage::fake('local');
        $this->createCurrentAcademicYear();
        $verifiedUser = User::factory()->create();

        $this->actingAs($verifiedUser, 'web')->postJson('/api/auth/verification/cor', [
            'cor' => UploadedFile::fake()->create('large.pdf', 10241, 'application/pdf'),
        ])->assertUnprocessable()->assertJsonValidationErrors('cor');
    }

    public function test_a_pending_cor_cannot_be_submitted_again(): void
    {
        Storage::fake('local');
        $this->createCurrentAcademicYear();
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/auth/verification/cor', [
            'cor' => UploadedFile::fake()->create('first.pdf', 100, 'application/pdf'),
        ])->assertCreated();

        $this->postJson('/api/auth/verification/cor', [
            'cor' => UploadedFile::fake()->create('duplicate.pdf', 100, 'application/pdf'),
        ])->assertConflict();

        $this->assertDatabaseCount('verification_attempts', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles('cor/'.$user->id));
    }

    public function test_unverified_email_students_can_browse_but_cannot_message_list_or_transact(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->getJson('/api/auth/listings')->assertOk();
        $this->actingAs($user)->getJson('/api/auth/conversations')->assertOk();

        $this->actingAs($user)->postJson('/api/auth/conversations', [])
            ->assertForbidden()
            ->assertJsonPath('message', 'Verify your WMSU email address before messaging, listing, or transacting.');
        $this->actingAs($user)->postJson('/api/auth/listings', [])->assertForbidden();
    }

    public function test_students_without_an_approved_cor_cannot_message_list_or_transact(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/auth/conversations')->assertOk();

        $this->actingAs($user)->postJson('/api/auth/conversations', [])
            ->assertForbidden()
            ->assertJsonPath('message', 'Your COR must be approved for the current academic year before messaging, listing, or transacting.');
        $this->actingAs($user)->postJson('/api/auth/listings', [])->assertForbidden();
    }

    private function registrationData(string $email): array
    {
        return [
            'first_name' => 'Campus',
            'last_name' => 'Student',
            'student_level' => 'undergraduate',
            'college' => 'College of Liberal Arts',
            'course' => 'Bachelor of Arts in History',
            'year_level' => 'First year',
            'email' => $email,
            'password' => 'SecurePassword2026',
            'password_confirmation' => 'SecurePassword2026',
        ];
    }

    private function configureGmailMail(string $password = 'test-app-password'): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.gmail.com',
            'mail.mailers.smtp.username' => 'student@wmsu.edu.ph',
            'mail.mailers.smtp.password' => $password,
            'mail.from.address' => 'student@wmsu.edu.ph',
        ]);
    }

    private function createCurrentAcademicYear(): AcademicYear
    {
        return AcademicYear::query()->create([
            'academic_year' => '2025-2026',
            'start_date' => '2025-07-01',
            'end_date' => '2026-06-30',
            'is_current' => true,
        ]);
    }
}
