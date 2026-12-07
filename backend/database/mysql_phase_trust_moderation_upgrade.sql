-- Add clear listing moderation reasons, history, and safe admin restoration.
-- Select the intended database before running this file.

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'listings' AND column_name = 'admin_moderation_reason'
    ),
    'SELECT 1',
    'ALTER TABLE listings ADD COLUMN admin_moderation_reason TEXT NULL AFTER listing_status'
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'listings' AND column_name = 'admin_moderated_at'
    ),
    'SELECT 1',
    'ALTER TABLE listings ADD COLUMN admin_moderated_at TIMESTAMP NULL AFTER admin_moderation_reason'
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'listings' AND column_name = 'admin_moderated_by'
    ),
    'SELECT 1',
    'ALTER TABLE listings ADD COLUMN admin_moderated_by BIGINT UNSIGNED NULL AFTER admin_moderated_at'
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @moderated_by_fk_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.table_constraints
        WHERE constraint_schema = DATABASE() AND table_name = 'listings'
            AND constraint_name = 'listings_admin_moderated_by_foreign'
    ),
    'SELECT 1',
    'ALTER TABLE listings ADD CONSTRAINT listings_admin_moderated_by_foreign FOREIGN KEY (admin_moderated_by) REFERENCES admins (id) ON DELETE SET NULL'
);
PREPARE moderated_by_fk_statement FROM @moderated_by_fk_sql;
EXECUTE moderated_by_fk_statement;
DEALLOCATE PREPARE moderated_by_fk_statement;

CREATE TABLE IF NOT EXISTS listing_moderation_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    listing_id BIGINT UNSIGNED NOT NULL,
    admin_id BIGINT UNSIGNED NOT NULL,
    action ENUM('archived', 'restored') NOT NULL,
    reason TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX listing_moderation_history_listing_id_created_at_index (listing_id, created_at),
    CONSTRAINT listing_moderation_history_listing_id_foreign FOREIGN KEY (listing_id) REFERENCES listings (id) ON DELETE RESTRICT,
    CONSTRAINT listing_moderation_history_admin_id_foreign FOREIGN KEY (admin_id) REFERENCES admins (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
