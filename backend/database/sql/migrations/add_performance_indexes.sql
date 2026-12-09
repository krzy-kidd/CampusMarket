-- Add composite and covering indexes for analytics, discovery, transactions, reviews, reports, and notifications.
-- Select the intended database before running this file.

SET @idx_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE() AND table_name = 'users' AND index_name = 'users_created_at_index'
    ),
    'SELECT 1',
    'ALTER TABLE users ADD INDEX users_created_at_index (created_at)'
);
PREPARE idx_stmt FROM @idx_sql;
EXECUTE idx_stmt;
DEALLOCATE PREPARE idx_stmt;

SET @idx_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE() AND table_name = 'verifications' AND index_name = 'verifications_year_status_user_index'
    ),
    'SELECT 1',
    'ALTER TABLE verifications ADD INDEX verifications_year_status_user_index (academic_year_id, submission_status, user_id)'
);
PREPARE idx_stmt FROM @idx_sql;
EXECUTE idx_stmt;
DEALLOCATE PREPARE idx_stmt;

SET @idx_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE() AND table_name = 'listings' AND index_name = 'listings_created_at_index'
    ),
    'SELECT 1',
    'ALTER TABLE listings ADD INDEX listings_created_at_index (created_at)'
);
PREPARE idx_stmt FROM @idx_sql;
EXECUTE idx_stmt;
DEALLOCATE PREPARE idx_stmt;

SET @idx_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE() AND table_name = 'transactions' AND index_name = 'transactions_listing_status_completed_at_index'
    ),
    'SELECT 1',
    'ALTER TABLE transactions ADD INDEX transactions_listing_status_completed_at_index (listing_id, transaction_status, completed_at)'
);
PREPARE idx_stmt FROM @idx_sql;
EXECUTE idx_stmt;
DEALLOCATE PREPARE idx_stmt;

SET @idx_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE() AND table_name = 'transactions' AND index_name = 'transactions_buyer_updated_id_index'
    ),
    'SELECT 1',
    'ALTER TABLE transactions ADD INDEX transactions_buyer_updated_id_index (buyer_id, updated_at, id)'
);
PREPARE idx_stmt FROM @idx_sql;
EXECUTE idx_stmt;
DEALLOCATE PREPARE idx_stmt;

SET @idx_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE() AND table_name = 'transactions' AND index_name = 'transactions_seller_updated_id_index'
    ),
    'SELECT 1',
    'ALTER TABLE transactions ADD INDEX transactions_seller_updated_id_index (seller_id, updated_at, id)'
);
PREPARE idx_stmt FROM @idx_sql;
EXECUTE idx_stmt;
DEALLOCATE PREPARE idx_stmt;

SET @idx_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE() AND table_name = 'reviews' AND index_name = 'reviews_reviewed_user_moderation_rating_index'
    ),
    'SELECT 1',
    'ALTER TABLE reviews ADD INDEX reviews_reviewed_user_moderation_rating_index (reviewed_user_id, moderation_status, rating, created_at)'
);
PREPARE idx_stmt FROM @idx_sql;
EXECUTE idx_stmt;
DEALLOCATE PREPARE idx_stmt;

SET @idx_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE() AND table_name = 'reports' AND index_name = 'reports_transaction_status_created_index'
    ),
    'SELECT 1',
    'ALTER TABLE reports ADD INDEX reports_transaction_status_created_index (transaction_id, report_status, created_at)'
);
PREPARE idx_stmt FROM @idx_sql;
EXECUTE idx_stmt;
DEALLOCATE PREPARE idx_stmt;

SET @idx_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.statistics
        WHERE table_schema = DATABASE() AND table_name = 'notifications' AND index_name = 'notifications_user_id_created_at_id_index'
    ),
    'SELECT 1',
    'ALTER TABLE notifications ADD INDEX notifications_user_id_created_at_id_index (user_id, created_at, id)'
);
PREPARE idx_stmt FROM @idx_sql;
EXECUTE idx_stmt;
DEALLOCATE PREPARE idx_stmt;
