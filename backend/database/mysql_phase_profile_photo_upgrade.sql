-- Add public student profile photos.
-- Select the intended database before running this file.

SET @profile_photo_column_exists = (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'users'
      AND COLUMN_NAME = 'profile_photo_path'
);

SET @profile_photo_upgrade_sql = IF(
    @profile_photo_column_exists = 0,
    'ALTER TABLE users ADD COLUMN profile_photo_path VARCHAR(500) NULL AFTER email_verified_at',
    'SELECT 1'
);

PREPARE profile_photo_upgrade_statement FROM @profile_photo_upgrade_sql;
EXECUTE profile_photo_upgrade_statement;
DEALLOCATE PREPARE profile_photo_upgrade_statement;
