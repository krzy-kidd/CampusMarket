-- Run once against an existing RECREO database after taking a backup.
-- New databases created from mysql_schema.sql do not have this column.
ALTER TABLE users DROP COLUMN student_id_number;
