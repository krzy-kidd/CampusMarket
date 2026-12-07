UPDATE listings
SET listing_status = 'available',
    updated_at = CURRENT_TIMESTAMP
WHERE id = :listing_id
  AND listing_status IN ('pending_agreement', 'locked');
