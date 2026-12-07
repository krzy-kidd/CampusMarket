<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Report extends Model
{
    public $timestamps = false;

    protected $hidden = ['evidence_path'];

    protected $appends = ['has_evidence'];

    protected $fillable = [
        'reporter_id',
        'reported_user_id',
        'listing_id',
        'transaction_id',
        'reason',
        'description',
        'evidence_path',
        'is_transaction_dispute',
        'report_status',
        'resolution_notes',
        'created_at',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'is_transaction_dispute' => 'boolean',
        ];
    }

    public function getHasEvidenceAttribute(): bool
    {
        return $this->evidence_path !== null;
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function reportedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_user_id');
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }
}
