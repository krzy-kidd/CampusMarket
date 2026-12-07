-- Track report-review hides and listings whose uploaded photos were removed.
-- The listing row remains as the compact item record referenced by reports,
-- conversations, transactions, and moderation history.
-- Select the intended database before running this file.

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = 'listings'
          AND column_name = 'admin_content_deleted_at'
    ),
    'SELECT 1',
    'ALTER TABLE listings ADD COLUMN admin_content_deleted_at TIMESTAMP NULL AFTER admin_moderated_by'
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = 'listings'
          AND column_name = 'admin_content_deletion_started_at'
    ),
    'SELECT 1',
    'ALTER TABLE listings ADD COLUMN admin_content_deletion_started_at TIMESTAMP NULL AFTER admin_content_deleted_at'
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = 'listings'
          AND column_name = 'admin_report_review_hidden_at'
    ),
    'SELECT 1',
    'ALTER TABLE listings ADD COLUMN admin_report_review_hidden_at TIMESTAMP NULL AFTER admin_content_deleted_at'
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;
