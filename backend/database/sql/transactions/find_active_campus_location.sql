SELECT id, name, zone, description
FROM campus_locations
WHERE id = :location_id
  AND is_active = TRUE
LIMIT 1;
