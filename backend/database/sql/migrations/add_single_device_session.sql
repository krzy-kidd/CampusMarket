-- Adds the per-user "only one active device" sign-in setting.
-- Back up the database first, then run once on an existing database.
ALTER TABLE users
    ADD COLUMN single_device_session TINYINT(1) NOT NULL DEFAULT 0 AFTER notification_preferences;
