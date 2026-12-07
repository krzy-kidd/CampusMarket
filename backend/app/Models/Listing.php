<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Listing extends Model
{
    protected $fillable = [
        'seller_id',
        'category_id',
        'subcategory_id',
        'title',
        'description',
        'price',
        'quantity_available',
        'condition_rating',
        'listing_status',
        'admin_moderation_reason',
        'admin_moderated_at',
        'admin_moderated_by',
        'admin_content_deleted_at',
        'admin_content_deletion_started_at',
        'admin_report_review_hidden_at',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'quantity_available' => 'integer',
            'condition_rating' => 'integer',
            'admin_moderated_at' => 'datetime',
            'admin_content_deleted_at' => 'datetime',
            'admin_content_deletion_started_at' => 'datetime',
            'admin_report_review_hidden_at' => 'datetime',
        ];
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(Subcategory::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ListingImage::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }
}
