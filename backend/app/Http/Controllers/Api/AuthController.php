<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\WmsuAcademicCatalog;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\TransientToken;
use Throwable;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email'))),
        ]);

        $studentLevel = (string) $request->input('student_level', '');
        $college = (string) $request->input('college', '');
        $course = (string) $request->input('course', '');
        $courseOptions = WmsuAcademicCatalog::courseOptions($studentLevel, $college);
        $validCourseValues = array_column($courseOptions, 'value');
        $courseTrack = WmsuAcademicCatalog::durationTrackForCourse($studentLevel, $college, $course);
        $yearLevels = WmsuAcademicCatalog::undergraduateYearLevels($courseTrack);

        $validated = $request->validate([
            'student_level' => ['required', Rule::in(WmsuAcademicCatalog::levels())],
            'college' => ['required', 'string', 'max:150', Rule::in(WmsuAcademicCatalog::collegesForLevel($studentLevel))],
            'course' => ['required', 'string', 'max:150', Rule::in($validCourseValues)],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => [
                'required',
                'email',
                'max:255',
                'ends_with:@'.config('campus.wmsu_email_domain'),
                'unique:users,email',
            ],
            'year_level' => [
                Rule::requiredIf($studentLevel === 'undergraduate'),
                'nullable',
                'string',
                'max:25',
                Rule::in($yearLevels),
            ],
            'section' => ['nullable', 'string', 'max:50'],
            'password' => ['required', 'confirmed', 'regex:/\A(?=.*[A-Za-z])(?=.*[0-9])[A-Za-z0-9]{8,}\z/'],
        ]);

        unset($validated['student_level']);

        $user = User::create($validated);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $verificationEmailSent = false;
        if ($this->emailDeliveryConfigured()) {
            try {
                $user->sendEmailVerificationNotification();
                $verificationEmailSent = true;
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return response()->json([
            'message' => $verificationEmailSent
                ? 'Your account was created. A 6-digit verification code was sent to your WMSU email address.'
                : 'Your account was created, but email delivery is not configured or sending failed. Set up SMTP, then request a new code.',
            'verification_email_sent' => $verificationEmailSent,
            'user' => $this->userPayload($user),
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email'))),
        ]);

        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::guard('web')->attempt($credentials)) {
            $this->recordFailedAdminLogin($credentials['email']);

            return response()->json([
                'message' => 'The supplied credentials are invalid.',
            ], 422);
        }

        $user = Auth::guard('web')->user();

        if ($user->account_status !== 'active'
            || ($user->admin && ! $user->admin->isActiveVerificationAdmin())) {
            if ($user->admin) {
                $this->recordAdminSecurityEvent($user->admin, 'admin_login_blocked');
            }
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return response()->json([
                'message' => 'This account is not active. Contact a campus administrator for assistance.',
            ], 403);
        }

        $request->session()->regenerate();

        return response()->json([
            'message' => 'Signed in successfully.',
            'user' => $this->userPayload($user),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $accessToken = $request->user()?->currentAccessToken();

        if ($accessToken && ! ($accessToken instanceof TransientToken)) {
            $accessToken->delete();
        } else {
            Auth::guard('web')->logout();
        }

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'Signed out successfully.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->userPayload($request->user())]);
    }

    public function sendVerificationCode(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Your email address is already verified.']);
        }

        if (! $this->emailDeliveryConfigured()) {
            return response()->json([
                'message' => 'Email delivery is not configured. Set up SMTP in the backend environment before requesting a code.',
            ], 503);
        }

        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'We could not send a verification code. Check the mail settings and try again.',
            ], 503);
        }

        return response()->json(['message' => 'A new 6-digit verification code has been sent to your WMSU email address.']);
    }

    public function verifyEmailCode(Request $request): JsonResponse
    {
        $validated = $request->validate(['code' => ['required', 'digits:6']]);
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Your email address is already verified.']);
        }

        $status = DB::transaction(function () use ($user, $validated): string {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($lockedUser->hasVerifiedEmail()) {
                return 'verified';
            }

            if (! $lockedUser->email_verification_code_hash || ! $lockedUser->email_verification_code_expires_at) {
                return 'missing';
            }

            if ($lockedUser->email_verification_code_expires_at->isPast()) {
                $lockedUser->forceFill([
                    'email_verification_code_hash' => null,
                    'email_verification_code_expires_at' => null,
                    'email_verification_code_attempts' => 0,
                ])->save();

                return 'expired';
            }

            if ($lockedUser->email_verification_code_attempts >= 5) {
                return 'locked';
            }

            if (! Hash::check($validated['code'], $lockedUser->email_verification_code_hash)) {
                $attempts = $lockedUser->email_verification_code_attempts + 1;
                $lockedUser->forceFill(['email_verification_code_attempts' => $attempts])->save();

                return $attempts >= 5 ? 'locked' : 'invalid';
            }

            $lockedUser->markEmailAsVerified();
            $lockedUser->forceFill([
                'email_verification_code_hash' => null,
                'email_verification_code_expires_at' => null,
                'email_verification_code_attempts' => 0,
            ])->save();
            event(new Verified($lockedUser));

            return 'verified';
        });

        if ($status !== 'verified') {
            $message = match ($status) {
                'missing' => 'Request a new verification code before trying again.',
                'expired' => 'That code has expired. Request a new code and try again.',
                'locked' => 'Too many incorrect attempts. Request a new code to continue.',
                default => 'That verification code is incorrect. Please try again.',
            };

            return response()->json(['message' => $message], 422);
        }

        return response()->json(['message' => 'Your WMSU email address has been verified.']);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate(['email' => ['required', 'email']]);
        $validated['email'] = Str::lower(trim($validated['email']));

        Password::sendResetLink($validated);

        return response()->json([
            'message' => 'If an account exists for that email address, a password reset link will be sent.',
        ], 202);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', 'regex:/\A(?=.*[A-Za-z])(?=.*[0-9])[A-Za-z0-9]{8,}\z/'],
        ]);
        $validated['email'] = Str::lower(trim($validated['email']));

        $status = Password::reset($validated, function (User $user, string $password): void {
            $user->forceFill([
                'password' => Hash::make($password),
                'remember_token' => Str::random(60),
            ])->save();
            $user->tokens()->delete();
            DB::table('sessions')->where('user_id', $user->getAuthIdentifier())->delete();

            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json([
                'message' => 'The password reset link is invalid or has expired.',
            ], 422);
        }

        return response()->json(['message' => 'Your password has been reset. You can now sign in.']);
    }

    private function userPayload(User $user): array
    {
        $currentAcademicYear = AcademicYear::query()
            ->where('is_current', true)
            ->first(['id', 'academic_year']);

        $verificationStatuses = $currentAcademicYear
            ? $user->verifications()
                ->where('academic_year_id', $currentAcademicYear->id)
                ->pluck('submission_status')
            : collect();

        return [
            'id' => $user->id,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'email' => $user->email,
            'profile_photo_url' => $user->profilePhotoUrl(),
            'email_verified' => $user->hasVerifiedEmail(),
            'account_status' => $user->account_status,
            'admin_role' => $user->admin?->isActiveVerificationAdmin() ? $user->admin->role : null,
            'current_academic_year' => $currentAcademicYear?->academic_year,
            'verification_status' => $verificationStatuses->first() ?? 'not_submitted',
            'is_verified_for_current_year' => $user->hasVerifiedEmail()
                && $user->account_status === 'active'
                && $verificationStatuses->contains('approved'),
        ];
    }

    private function emailDeliveryConfigured(): bool
    {
        $mailer = config('mail.default');

        if (in_array($mailer, ['log', 'array'], true)) {
            return false;
        }

        if ($mailer !== 'smtp') {
            return true;
        }

        $host = strtolower(trim((string) config('mail.mailers.smtp.host')));
        $username = trim((string) config('mail.mailers.smtp.username'));
        $password = trim((string) config('mail.mailers.smtp.password'));
        $fromAddress = config('mail.from.address');

        if (
            $host === ''
            || ! is_string($fromAddress)
            || filter_var($fromAddress, FILTER_VALIDATE_EMAIL) === false
        ) {
            return false;
        }

        if ($host === 'smtp.gmail.com') {
            return $username !== '' && $password !== '';
        }

        return ($username === '') === ($password === '');
    }

    private function recordFailedAdminLogin(string $email): void
    {
        $admin = Admin::query()
            ->whereHas('user', fn ($query) => $query->where('email', $email))
            ->first();

        if ($admin !== null) {
            $this->recordAdminSecurityEvent($admin, 'admin_login_failed');
        }
    }

    private function recordAdminSecurityEvent(Admin $admin, string $action): void
    {
        AuditLog::query()->create([
            'admin_id' => $admin->id,
            'action' => $action,
            'target_type' => 'admin',
            'target_id' => $admin->id,
            'created_at' => now(),
        ]);
    }
}
