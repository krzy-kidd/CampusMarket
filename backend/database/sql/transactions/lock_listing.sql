UPDATE listings
SET listing_status = 'locked',
    updated_at = CURRENT_TIMESTAMP
WHERE id = :listing_id;
