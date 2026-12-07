UPDATE campus_locations
SET is_active = :is_active,
    updated_at = CURRENT_TIMESTAMP
WHERE id = :location_id;
