<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class PlatformSetting extends Model
{
    private const CACHE_PREFIX = 'campus.platform_setting.';

    protected $fillable = [
        'setting_key',
        'setting_value',
        'updated_by',
    ];

    protected static function booted(): void
    {
        static::saved(fn (self $setting) => static::forgetKey($setting->setting_key));
        static::deleted(fn (self $setting) => static::forgetKey($setting->setting_key));
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'updated_by');
    }

    public static function sellerUnlockResponseHours(): int
    {
        $value = static::cachedValue('seller_unlock_response_hours');

        return $value === null ? 0 : (int) $value;
    }

    /**
     * Hours a cancellation request stays open before it is resolved automatically.
     */
    public static function cancellationResponseHours(): int
    {
        $hours = (int) (static::cachedValue('cancellation_response_hours') ?? 0);

        return $hours >= 1 ? $hours : 24;
    }

    public static function forgetKey(string $key): void
    {
        Cache::forget(self::CACHE_PREFIX.$key);
    }

    private static function cachedValue(string $key): ?string
    {
        if (app()->runningUnitTests()) {
            return static::query()->where('setting_key', $key)->value('setting_value');
        }

        return Cache::remember(
            self::CACHE_PREFIX.$key,
            300,
            fn (): ?string => static::query()->where('setting_key', $key)->value('setting_value'),
        );
    }
}
