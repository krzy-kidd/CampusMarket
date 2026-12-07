SELECT id
FROM campus_locations
WHERE LOWER(name) = LOWER(:name)
LIMIT 1;
