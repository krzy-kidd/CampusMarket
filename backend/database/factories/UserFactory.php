<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\User;
use App\Models\Verification;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'account_status' => 'active',
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Give the student an approved COR for the current academic year.
     */
    public function verified(): static
    {
        return $this->afterCreating(function (User $user): void {
            $academicYear = AcademicYear::query()->firstWhere('is_current', true)
                ?? AcademicYear::query()->create([
                    'academic_year' => '2026-2027',
                    'start_date' => '2026-08-01',
                    'end_date' => '2027-07-31',
                    'is_current' => true,
                ]);
            Verification::query()->create([
                'user_id' => $user->id,
                'academic_year_id' => $academicYear->id,
                'cor_file_path' => 'cor/'.$user->id.'/document.pdf',
                'submission_status' => 'approved',
                'submitted_at' => now(),
                'reviewed_at' => now(),
            ]);
        });
    }
}
