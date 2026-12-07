INSERT INTO campus_locations (name, zone, description, is_active, created_at, updated_at)
VALUES (:name, :zone, :description, TRUE, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP);
