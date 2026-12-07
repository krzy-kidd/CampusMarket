-- Add campus-location references and one-time meetup reminder markers.
-- Select the intended database before running this file.

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'transactions' AND column_name = 'meetup_location_id'
    ),
    'SELECT 1',
    'ALTER TABLE transactions ADD COLUMN meetup_location_id BIGINT UNSIGNED NULL AFTER meetup_location'
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'transactions' AND column_name = 'meetup_reminder_24h_sent_at'
    ),
    'SELECT 1',
    'ALTER TABLE transactions ADD COLUMN meetup_reminder_24h_sent_at TIMESTAMP NULL AFTER meetup_location_id'
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'transactions' AND column_name = 'meetup_reminder_2h_sent_at'
    ),
    'SELECT 1',
    'ALTER TABLE transactions ADD COLUMN meetup_reminder_2h_sent_at TIMESTAMP NULL AFTER meetup_reminder_24h_sent_at'
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @meetup_location_fk_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.table_constraints
        WHERE constraint_schema = DATABASE()
            AND table_name = 'transactions'
            AND constraint_name = 'transactions_meetup_location_id_foreign'
    ),
    'SELECT 1',
    'ALTER TABLE transactions ADD CONSTRAINT transactions_meetup_location_id_foreign FOREIGN KEY (meetup_location_id) REFERENCES campus_locations (id) ON DELETE SET NULL'
);
PREPARE meetup_location_fk_statement FROM @meetup_location_fk_sql;
EXECUTE meetup_location_fk_statement;
DEALLOCATE PREPARE meetup_location_fk_statement;
