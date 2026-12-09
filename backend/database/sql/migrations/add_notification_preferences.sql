-- Adds per-user email notification preferences.
-- Back up the database first, then run once on an existing database.
ALTER TABLE users
    ADD COLUMN notification_preferences JSON NULL AFTER remember_token;
