<?php

namespace App\Models;

use App\Notifications\EmailVerificationOtp;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;
use Throwable;

#[Fillable([
    'first_name',
    'last_name',
    'email',
    'password',
    'college',
    'course',
    'year_level',
    'section',
    'account_status',
    'profile_photo_path',
])]
#[Hidden([
    'password',
    'remember_token',
    'email_verification_code_hash',
    'email_verification_code_expires_at',
    'email_verification_code_attempts',
    'profile_photo_path',
])]
class User extends Authenticatable implements MustVerifyEmail
{
    public const NOTIFICATION_PREFERENCE_DEFAULTS = [
        'email_transaction_updates' => true,
        'email_unread_message_reminders' => true,
    ];

    public const ADMIN_NOTIFICATION_PREFERENCE_DEFAULTS = [
        'email_admin_verification_submissions' => true,
        'email_admin_marketplace_reports' => true,
        'email_admin_dispute_reviews' => true,
        'email_admin_student_account_alerts' => true,
    ];

    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'email_verification_code_expires_at' => 'datetime',
            'email_verification_code_attempts' => 'integer',
            'notification_preferences' => 'array',
            'single_device_session' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function sendEmailVerificationNotification(): void
    {
        if ($this->hasVerifiedEmail()) {
            return;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->forceFill([
            'email_verification_code_hash' => Hash::make($code),
            'email_verification_code_expires_at' => now()->addMinutes(10),
            'email_verification_code_attempts' => 0,
        ])->save();

        try {
            $this->notify(new EmailVerificationOtp($code));
        } catch (Throwable $exception) {
            $this->forceFill([
                'email_verification_code_hash' => null,
                'email_verification_code_expires_at' => null,
                'email_verification_code_attempts' => 0,
            ])->save();

            throw $exception;
        }
    }

    public function admin(): HasOne
    {
        return $this->hasOne(Admin::class);
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(Verification::class);
    }

    public function verificationAttempts(): HasMany
    {
        return $this->hasMany(VerificationAttempt::class);
    }

    public function isVerifiedForCurrentAcademicYear(): bool
    {
        if (! $this->hasVerifiedEmail() || $this->account_status !== 'active') {
            return false;
        }

        $academicYearId = AcademicYear::currentId();

        return $academicYearId !== null
            && $this->verifications()
                ->where('academic_year_id', $academicYearId)
                ->where('submission_status', 'approved')
                ->exists();
    }

    /**
     * @return array<string, bool>
     */
    public function notificationPreferences(): array
    {
        return $this->mergeNotificationPreferences($this->notificationPreferenceDefaults());
    }

    /**
     * @return array<string, bool>
     */
    public function notificationPreferenceDefaults(): array
    {
        return $this->hasActiveAdminRole()
            ? self::ADMIN_NOTIFICATION_PREFERENCE_DEFAULTS
            : self::NOTIFICATION_PREFERENCE_DEFAULTS;
    }

    public function hasActiveAdminRole(): bool
    {
        return $this->admin?->isActiveVerificationAdmin() ?? false;
    }

    public function wantsNotification(string $key): bool
    {
        $defaults = self::NOTIFICATION_PREFERENCE_DEFAULTS + self::ADMIN_NOTIFICATION_PREFERENCE_DEFAULTS;

        return $this->mergeNotificationPreferences($defaults)[$key] ?? true;
    }

    /**
     * @param  array<string, bool>  $defaults
     * @return array<string, bool>
     */
    private function mergeNotificationPreferences(array $defaults): array
    {
        $stored = is_array($this->notification_preferences) ? $this->notification_preferences : [];

        return array_map(
            fn (mixed $value): bool => (bool) $value,
            array_merge($defaults, array_intersect_key($stored, $defaults)),
        );
    }

    public function profilePhotoUrl(): ?string
    {
        if (! $this->profile_photo_path) {
            return null;
        }

        return Storage::disk((string) config('campus.listing_image_disk', 'public'))
            ->url($this->profile_photo_path);
    }

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class, 'seller_id');
    }

    public function buyerConversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'buyer_id');
    }

    public function sellerConversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'seller_id');
    }

    public function sentMessages(): HasMany
    {
        return $this->hasMany(Message::class, 'sender_id');
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Transaction::class, 'buyer_id');
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Transaction::class, 'seller_id');
    }

    public function transactionEvents(): HasMany
    {
        return $this->hasMany(TransactionEvent::class, 'actor_id');
    }

    public function writtenReviews(): HasMany
    {
        return $this->hasMany(Review::class, 'reviewer_id');
    }

    public function receivedReviews(): HasMany
    {
        return $this->hasMany(Review::class, 'reviewed_user_id');
    }

    public function campusNotifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }
}
