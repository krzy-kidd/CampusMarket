<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class AcademicYear extends Model
{
    public const CURRENT_CACHE_KEY = 'campus.current_academic_year';

    protected $fillable = [
        'academic_year',
        'start_date',
        'end_date',
        'is_current',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'is_current' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => static::forgetCurrentCache());
        static::deleted(fn () => static::forgetCurrentCache());
    }

    public static function current(): ?self
    {
        $payload = static::currentPayload();
        if ($payload === null) {
            return null;
        }

        $academicYear = new static;
        $academicYear->forceFill($payload);
        $academicYear->exists = true;
        $academicYear->syncOriginal();

        return $academicYear;
    }

    public static function currentId(): ?int
    {
        $payload = static::currentPayload();

        return $payload === null ? null : (int) $payload['id'];
    }

    /**
     * Cache only scalar arrays so Laravel's `serializable_classes => false`
     * never unserializes Eloquent models as `__PHP_Incomplete_Class`.
     *
     * @return array{id: int, academic_year: string}|null
     */
    private static function currentPayload(): ?array
    {
        $fetch = static function (): ?array {
            $row = static::query()->where('is_current', true)->first(['id', 'academic_year']);

            return $row === null ? null : [
                'id' => (int) $row->id,
                'academic_year' => (string) $row->academic_year,
            ];
        };

        if (app()->runningUnitTests()) {
            return $fetch();
        }

        $cached = Cache::get(self::CURRENT_CACHE_KEY);
        if (is_array($cached) && isset($cached['id'], $cached['academic_year'])) {
            return $cached;
        }
        if ($cached === false) {
            return null;
        }

        // Overwrite missing or legacy incomplete-class cache entries with plain array data.
        $payload = $fetch();
        Cache::put(self::CURRENT_CACHE_KEY, $payload ?? false, 300);

        return $payload;
    }

    public static function forgetCurrentCache(): void
    {
        Cache::forget(self::CURRENT_CACHE_KEY);
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(Verification::class);
    }
}
