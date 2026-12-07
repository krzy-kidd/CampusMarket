UPDATE listings
SET quantity_available = quantity_available - 1,
    listing_status = CASE
        WHEN quantity_available = 0 THEN 'sold'
        ELSE 'available'
    END,
    updated_at = CURRENT_TIMESTAMP
WHERE id = :listing_id
  AND quantity_available > 0;
