<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Verification;
use App\Models\VerificationAttempt;
use App\Notifications\VerificationReviewed;
use App\Support\SqlFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminVerificationController extends Controller
{
    public function index(): JsonResponse
    {
        $verifications = Verification::query()
            ->where('submission_status', 'pending')
            ->with([
                'user:id,first_name,last_name,email,profile_photo_path',
                'academicYear:id,academic_year',
                'currentAttempt:id,attempt_number,submission_status,created_at',
            ])
            ->orderBy('created_at')
            ->paginate(20);

        $verifications->getCollection()->each(function (Verification $verification): void {
            if ($verification->user !== null) {
                $verification->user->setAttribute('profile_photo_url', $verification->user->profilePhotoUrl());
            }
        });

        return response()->json($verifications);
    }

    public function review(Request $request, Verification $verification, VerificationAttempt $attempt): JsonResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'admin_notes' => ['nullable', 'required_if:decision,rejected', 'string', 'max:2000'],
        ]);

        abort_unless(
            $verification->current_attempt_id === $attempt->id
                && $attempt->verification_id === $verification->id
                && $verification->submission_status === 'pending'
                && $attempt->submission_status === 'pending',
            409,
            'This submission is no longer awaiting review.',
        );

        [$user, $academicYear] = DB::transaction(function () use ($request, $verification, $attempt, $validated): array {
            $lockedVerification = Verification::query()
                ->with('academicYear:id,academic_year')
                ->whereKey($verification->id)
                ->lockForUpdate()
                ->firstOrFail();
            $lockedAttempt = VerificationAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();

            abort_unless(
                $lockedVerification->current_attempt_id === $lockedAttempt->id
                    && $lockedVerification->submission_status === 'pending'
                    && $lockedAttempt->submission_status === 'pending',
                409,
                'This submission is no longer awaiting review.',
            );

            $lockedAttempt->update([
                'submission_status' => $validated['decision'],
                'admin_notes' => $validated['admin_notes'] ?? null,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);

            $lockedVerification->update([
                'submission_status' => $validated['decision'],
                'admin_notes' => $validated['admin_notes'] ?? null,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);

            $admin = Admin::query()->where('user_id', $request->user()->id)->firstOrFail();
            AuditLog::query()->create([
                'admin_id' => $admin->id,
                'action' => 'cor_verification_'.$validated['decision'],
                'target_type' => 'verification_attempt',
                'target_id' => $lockedAttempt->id,
                'created_at' => now(),
            ]);

            $academicYear = $lockedVerification->academicYear->academic_year;
            SqlFile::execute('notifications/insert', [
                'user_id' => $lockedVerification->user_id,
                'notification_type' => 'cor_verification_reviewed',
                'message' => 'Your COR submission for '.$academicYear.' was '.$validated['decision'].'.',
                'action_url' => '/account',
                'created_at' => now(),
            ]);

            return [$lockedVerification->user, $academicYear];
        });

        $sendEmail = static function () use ($user, $validated, $academicYear): void {
            try {
                $user->notify(new VerificationReviewed(
                    $validated['decision'],
                    $validated['admin_notes'] ?? null,
                    $academicYear,
                ));
            } catch (\Throwable $exception) {
                report($exception);
            }
        };

        if (app()->runningUnitTests()) {
            $sendEmail();
        } else {
            defer($sendEmail);
        }

        return response()->json(['message' => 'The COR submission was reviewed.']);
    }
}
