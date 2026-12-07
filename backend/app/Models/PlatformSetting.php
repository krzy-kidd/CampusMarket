<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformSetting extends Model
{
    protected $fillable = [
        'setting_key',
        'setting_value',
        'updated_by',
    ];

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'updated_by');
    }

    /**
     * Hours a cancellation request stays open before it is resolved automatically.
     */
    public static function cancellationResponseHours(): int
    {
        $hours = (int) static::query()
            ->where('setting_key', 'cancellation_response_hours')
            ->value('setting_value');

        return $hours >= 1 ? $hours : 24;
    }
}
