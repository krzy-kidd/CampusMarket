-- Additive upgrade for databases missing admin MFA, moderation, and safety fields.
-- Select the intended database before running. Do not use this file for tests;
-- the test harness recreates its isolated recreo_test schema from mysql_schema.sql.

-- MySQL 8.4 does not support ADD COLUMN IF NOT EXISTS. Check the active
-- database's information_schema before preparing each ALTER statement so this
-- upgrade can safely be rerun.
CREATE TABLE IF NOT EXISTS campus_locations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL UNIQUE,
    zone VARCHAR(100) NOT NULL,
    description VARCHAR(500) NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX campus_locations_is_active_zone_name_index (is_active, zone, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO campus_locations (name, zone, description, is_active, created_at, updated_at)
VALUES
    ('Main Library Entrance', 'Central Campus', 'Meet in the public area by the main library entrance.', TRUE, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP),
    ('Student Center Entrance', 'Central Campus', 'Meet in the public area outside the student center.', TRUE, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP),
    ('Main Gate Security Post', 'Central Campus', 'Meet in the public area near the staffed main gate security post.', TRUE, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
ON DUPLICATE KEY UPDATE name = VALUES(name);

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'admins' AND column_name = 'mfa_secret'
    ),
    'SELECT 1',
    'ALTER TABLE admins ADD COLUMN mfa_secret TEXT NULL'
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'reports' AND column_name = 'is_transaction_dispute'
    ),
    'SELECT 1',
    'ALTER TABLE reports ADD COLUMN is_transaction_dispute BOOLEAN NOT NULL DEFAULT FALSE'
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'admins' AND column_name = 'mfa_recovery_codes'
    ),
    'SELECT 1',
    'ALTER TABLE admins ADD COLUMN mfa_recovery_codes JSON NULL'
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'admins' AND column_name = 'mfa_enabled_at'
    ),
    'SELECT 1',
    'ALTER TABLE admins ADD COLUMN mfa_enabled_at TIMESTAMP NULL'
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'reviews' AND column_name = 'moderation_status'
    ),
    'SELECT 1',
    'ALTER TABLE reviews ADD COLUMN moderation_status ENUM(''visible'', ''hidden'', ''removed'') NOT NULL DEFAULT ''visible'''
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'reviews' AND column_name = 'moderated_by'
    ),
    'SELECT 1',
    'ALTER TABLE reviews ADD COLUMN moderated_by BIGINT UNSIGNED NULL'
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'reviews' AND column_name = 'moderation_reason'
    ),
    'SELECT 1',
    'ALTER TABLE reviews ADD COLUMN moderation_reason TEXT NULL'
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'reviews' AND column_name = 'moderated_at'
    ),
    'SELECT 1',
    'ALTER TABLE reviews ADD COLUMN moderated_at TIMESTAMP NULL'
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'reports' AND column_name = 'evidence_path'
    ),
    'SELECT 1',
    'ALTER TABLE reports ADD COLUMN evidence_path VARCHAR(500) NULL'
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'transactions' AND column_name = 'cancelled_at'
    ),
    'SELECT 1',
    'ALTER TABLE transactions ADD COLUMN cancelled_at TIMESTAMP NULL'
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'transactions' AND column_name = 'disputed_at'
    ),
    'SELECT 1',
    'ALTER TABLE transactions ADD COLUMN disputed_at TIMESTAMP NULL'
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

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

SET @review_moderator_fk_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.table_constraints
        WHERE constraint_schema = DATABASE()
            AND table_name = 'reviews'
            AND constraint_name = 'reviews_moderated_by_foreign'
    ),
    'SELECT 1',
    'ALTER TABLE reviews ADD CONSTRAINT reviews_moderated_by_foreign FOREIGN KEY (moderated_by) REFERENCES admins (id) ON DELETE SET NULL'
);
PREPARE review_moderator_fk_statement FROM @review_moderator_fk_sql;
EXECUTE review_moderator_fk_statement;
DEALLOCATE PREPARE review_moderator_fk_statement;

CREATE TABLE IF NOT EXISTS review_moderation_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    review_id BIGINT UNSIGNED NOT NULL,
    admin_id BIGINT UNSIGNED NOT NULL,
    action ENUM('hidden', 'removed', 'restored') NOT NULL,
    reason TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX review_moderation_history_review_id_created_at_index (review_id, created_at),
    CONSTRAINT review_moderation_history_review_id_foreign FOREIGN KEY (review_id) REFERENCES reviews (id) ON DELETE RESTRICT,
    CONSTRAINT review_moderation_history_admin_id_foreign FOREIGN KEY (admin_id) REFERENCES admins (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
