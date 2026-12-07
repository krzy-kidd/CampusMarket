UPDATE campus_locations
SET is_active = FALSE
WHERE id = :location_id;
