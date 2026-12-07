SELECT id, name, zone, description
FROM campus_locations
WHERE is_active = TRUE
ORDER BY zone, name;
