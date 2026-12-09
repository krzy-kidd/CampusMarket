-- Adds admin-to-user direct notices.
-- Back up the database first, then run once on an existing database.

CREATE TABLE IF NOT EXISTS admin_notices (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    sender_id BIGINT UNSIGNED NOT NULL,
    recipient_id BIGINT UNSIGNED NOT NULL,
    subject VARCHAR(150) NOT NULL,
    body TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX admin_notices_recipient_id_created_at_index (recipient_id, created_at),
    INDEX admin_notices_sender_id_created_at_index (sender_id, created_at),
    CONSTRAINT admin_notices_sender_id_foreign FOREIGN KEY (sender_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT admin_notices_recipient_id_foreign FOREIGN KEY (recipient_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
