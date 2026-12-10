-- RECREO Least-Privilege Database Users and Access Control
-- Compatible with MySQL 8.0+ and MariaDB 10.4+ (XAMPP).
-- Run as a privileged DBA account after importing backend/database/mysql_schema.sql.
-- Update the placeholder passwords before applying in any environment.

-- 1. Application runtime user: restricted to DML on the `recreo` schema only.
--    No DDL (CREATE, ALTER, DROP, INDEX), no GRANT OPTION, no FILE/SUPER, and no global *.* privileges.
CREATE USER IF NOT EXISTS 'recreo_app'@'localhost' IDENTIFIED BY 'CHANGE_ME_STRONG_APP_PASSWORD';
CREATE USER IF NOT EXISTS 'recreo_app'@'127.0.0.1' IDENTIFIED BY 'CHANGE_ME_STRONG_APP_PASSWORD';

REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'recreo_app'@'localhost';
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'recreo_app'@'127.0.0.1';

GRANT SELECT, INSERT, UPDATE, DELETE ON recreo.* TO 'recreo_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON recreo.* TO 'recreo_app'@'127.0.0.1';

-- 2. Read-only reporting user: restricted to SELECT on reporting views only.
--    Demonstrates GRANT followed by explicit REVOKE of write privileges on the views.
CREATE USER IF NOT EXISTS 'recreo_reporter'@'localhost' IDENTIFIED BY 'CHANGE_ME_STRONG_REPORTER_PASSWORD';

REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'recreo_reporter'@'localhost';

GRANT SELECT, INSERT, UPDATE, DELETE ON recreo.v_verified_available_listings TO 'recreo_reporter'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON recreo.v_seller_reputation_summary TO 'recreo_reporter'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON recreo.v_transaction_overview TO 'recreo_reporter'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON recreo.v_open_moderation_queue TO 'recreo_reporter'@'localhost';

REVOKE INSERT, UPDATE, DELETE ON recreo.v_verified_available_listings FROM 'recreo_reporter'@'localhost';
REVOKE INSERT, UPDATE, DELETE ON recreo.v_seller_reputation_summary FROM 'recreo_reporter'@'localhost';
REVOKE INSERT, UPDATE, DELETE ON recreo.v_transaction_overview FROM 'recreo_reporter'@'localhost';
REVOKE INSERT, UPDATE, DELETE ON recreo.v_open_moderation_queue FROM 'recreo_reporter'@'localhost';

FLUSH PRIVILEGES;

-- Verify effective grants:
-- SHOW GRANTS FOR 'recreo_app'@'localhost';
-- SHOW GRANTS FOR 'recreo_reporter'@'localhost';

-- 3. Optional LOCAL DEVELOPMENT ONLY: the PHPUnit harness rebuilds the
--    isolated `recreo_test` schema (DDL included) on every run, so tests
--    cannot run as the production least-privilege account above. On a local
--    machine only, grant the app user full access to the test database:
-- GRANT ALL PRIVILEGES ON recreo_test.* TO 'recreo_app'@'localhost';
-- GRANT ALL PRIVILEGES ON recreo_test.* TO 'recreo_app'@'127.0.0.1';
-- FLUSH PRIVILEGES;
-- Do not apply this section in production.
