-- RECREO MySQL 8+ schema.
-- Import once into an empty database. Do not import over an existing database.

CREATE DATABASE IF NOT EXISTS recreo
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE recreo;

CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    email_verified_at TIMESTAMP NULL,
    profile_photo_path VARCHAR(500) NULL,
    email_verification_code_hash VARCHAR(255) NULL,
    email_verification_code_expires_at TIMESTAMP NULL,
    email_verification_code_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    password VARCHAR(255) NOT NULL,
    college VARCHAR(150) NULL,
    course VARCHAR(150) NULL,
    year_level VARCHAR(25) NULL,
    section VARCHAR(50) NULL,
    account_status ENUM('active', 'restricted', 'suspended', 'deactivated') NOT NULL DEFAULT 'active',
    remember_token VARCHAR(100) NULL,
    notification_preferences JSON NULL,
    single_device_session TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX users_created_at_index (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_reset_tokens (
    email VARCHAR(255) NOT NULL PRIMARY KEY,
    token VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sessions (
    id VARCHAR(255) NOT NULL PRIMARY KEY,
    user_id BIGINT UNSIGNED NULL,
    ip_address VARCHAR(45) NULL,
    user_agent TEXT NULL,
    payload LONGTEXT NOT NULL,
    last_activity INT NOT NULL,
    INDEX sessions_user_id_index (user_id),
    INDEX sessions_last_activity_index (last_activity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cache (
    `key` VARCHAR(255) NOT NULL PRIMARY KEY,
    value MEDIUMTEXT NOT NULL,
    expiration BIGINT NOT NULL,
    INDEX cache_expiration_index (expiration)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cache_locks (
    `key` VARCHAR(255) NOT NULL PRIMARY KEY,
    owner VARCHAR(255) NOT NULL,
    expiration BIGINT NOT NULL,
    INDEX cache_locks_expiration_index (expiration)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS jobs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    queue VARCHAR(255) NOT NULL,
    payload LONGTEXT NOT NULL,
    attempts SMALLINT UNSIGNED NOT NULL,
    reserved_at INT UNSIGNED NULL,
    available_at INT UNSIGNED NOT NULL,
    created_at INT UNSIGNED NOT NULL,
    INDEX jobs_queue_index (queue)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS job_batches (
    id VARCHAR(255) NOT NULL PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    total_jobs INT NOT NULL,
    pending_jobs INT NOT NULL,
    failed_jobs INT NOT NULL,
    failed_job_ids LONGTEXT NOT NULL,
    options MEDIUMTEXT NULL,
    cancelled_at INT NULL,
    created_at INT NOT NULL,
    finished_at INT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS failed_jobs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid VARCHAR(255) NOT NULL UNIQUE,
    connection VARCHAR(255) NOT NULL,
    queue VARCHAR(255) NOT NULL,
    payload LONGTEXT NOT NULL,
    exception LONGTEXT NOT NULL,
    failed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX failed_jobs_connection_queue_failed_at_index (connection, queue, failed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS personal_access_tokens (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tokenable_type VARCHAR(255) NOT NULL,
    tokenable_id BIGINT UNSIGNED NOT NULL,
    name TEXT NOT NULL,
    token VARCHAR(64) NOT NULL UNIQUE,
    abilities TEXT NULL,
    last_used_at TIMESTAMP NULL,
    expires_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX personal_access_tokens_tokenable_type_tokenable_id_index (tokenable_type, tokenable_id),
    INDEX personal_access_tokens_expires_at_index (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admins (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL UNIQUE,
    role ENUM('verification_admin', 'super_admin') NOT NULL,
    account_status ENUM('active', 'deactivated') NOT NULL DEFAULT 'active',
    mfa_secret TEXT NULL,
    mfa_recovery_codes JSON NULL,
    mfa_enabled_at TIMESTAMP NULL,
    active_super_admin_guard TINYINT UNSIGNED GENERATED ALWAYS AS
      (CASE WHEN role = 'super_admin' AND account_status = 'active' THEN 1 ELSE NULL END) STORED UNIQUE,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT admins_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academic_years (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    academic_year VARCHAR(20) NOT NULL UNIQUE,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    is_current TINYINT(1) NOT NULL DEFAULT 0,
    current_year_guard TINYINT UNSIGNED GENERATED ALWAYS AS
      (CASE WHEN is_current = 1 THEN 1 ELSE NULL END) STORED UNIQUE,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT academic_years_date_order_check CHECK (start_date <= end_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS verifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    cor_file_path VARCHAR(1024) NOT NULL,
    submission_status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    submitted_at TIMESTAMP NOT NULL,
    reviewed_at TIMESTAMP NULL,
    reviewed_by BIGINT UNSIGNED NULL,
    current_attempt_id BIGINT UNSIGNED NULL UNIQUE,
    rejection_reason TEXT NULL,
    admin_notes TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY verifications_user_id_academic_year_id_unique (user_id, academic_year_id),
    INDEX verifications_submission_status_submitted_at_index (submission_status, submitted_at),
    INDEX verifications_year_status_user_index (academic_year_id, submission_status, user_id),
    CONSTRAINT verifications_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT verifications_academic_year_id_foreign FOREIGN KEY (academic_year_id) REFERENCES academic_years (id) ON DELETE RESTRICT,
    CONSTRAINT verifications_reviewed_by_foreign FOREIGN KEY (reviewed_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS categories (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    category_name VARCHAR(150) NOT NULL,
    description TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY categories_category_name_unique (category_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subcategories (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    category_id BIGINT UNSIGNED NOT NULL,
    subcategory_name VARCHAR(150) NOT NULL,
    description TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY subcategories_category_id_subcategory_name_unique (category_id, subcategory_name),
    UNIQUE KEY subcategories_id_category_id_unique (id, category_id),
    CONSTRAINT subcategories_category_id_foreign FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO categories (category_name) VALUES
('Textbooks and Educational Materials'),
('Electronics and Gadgets'),
('Clothing and Accessories'),
('Dormitory Essentials'),
('School Supplies');

INSERT IGNORE INTO subcategories (category_id, subcategory_name)
SELECT category.id, seed.subcategory_name
FROM categories AS category
JOIN (
    SELECT 'Textbooks and Educational Materials' AS category_name, 'Textbooks' AS subcategory_name
    UNION ALL SELECT 'Textbooks and Educational Materials', 'Reviewers'
    UNION ALL SELECT 'Textbooks and Educational Materials', 'Notebooks'
    UNION ALL SELECT 'Textbooks and Educational Materials', 'Reference Materials'
    UNION ALL SELECT 'Electronics and Gadgets', 'Laptops'
    UNION ALL SELECT 'Electronics and Gadgets', 'Smartphones'
    UNION ALL SELECT 'Electronics and Gadgets', 'Tablets'
    UNION ALL SELECT 'Electronics and Gadgets', 'Keyboards'
    UNION ALL SELECT 'Electronics and Gadgets', 'Computer Accessories'
    UNION ALL SELECT 'Electronics and Gadgets', 'Headphones and Earphones'
    UNION ALL SELECT 'Electronics and Gadgets', 'Other Electronic Devices'
    UNION ALL SELECT 'Clothing and Accessories', 'T-shirts'
    UNION ALL SELECT 'Clothing and Accessories', 'Pants'
    UNION ALL SELECT 'Clothing and Accessories', 'Jackets'
    UNION ALL SELECT 'Clothing and Accessories', 'Shoes'
    UNION ALL SELECT 'Clothing and Accessories', 'Bags'
    UNION ALL SELECT 'Clothing and Accessories', 'Accessories'
    UNION ALL SELECT 'Dormitory Essentials', 'Electric Fans'
    UNION ALL SELECT 'Dormitory Essentials', 'Lamps'
    UNION ALL SELECT 'Dormitory Essentials', 'Storage Organizers'
    UNION ALL SELECT 'Dormitory Essentials', 'Small Appliances'
    UNION ALL SELECT 'Dormitory Essentials', 'Other Dormitory Essentials'
    UNION ALL SELECT 'School Supplies', 'Pens and Pencils'
    UNION ALL SELECT 'School Supplies', 'Calculators'
    UNION ALL SELECT 'School Supplies', 'Art Materials'
    UNION ALL SELECT 'School Supplies', 'Other School Supplies'
) AS seed ON seed.category_name = category.category_name;

CREATE TABLE IF NOT EXISTS listings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    seller_id BIGINT UNSIGNED NOT NULL,
    category_id BIGINT UNSIGNED NOT NULL,
    subcategory_id BIGINT UNSIGNED NULL,
    title VARCHAR(200) NOT NULL,
    description TEXT NOT NULL,
    price DECIMAL(10,2) UNSIGNED NOT NULL,
    quantity_available SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    condition_rating TINYINT UNSIGNED NOT NULL,
    listing_status ENUM('available', 'pending_agreement', 'locked', 'sold', 'archived') NOT NULL DEFAULT 'available',
    admin_moderation_reason TEXT NULL,
    admin_moderated_at TIMESTAMP NULL,
    admin_moderated_by BIGINT UNSIGNED NULL,
    admin_content_deleted_at TIMESTAMP NULL,
    admin_content_deletion_started_at TIMESTAMP NULL,
    admin_report_review_hidden_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX listings_listing_status_created_at_index (listing_status, created_at),
    INDEX listings_category_id_listing_status_index (category_id, listing_status),
    INDEX listings_subcategory_id_listing_status_index (subcategory_id, listing_status),
    INDEX listings_seller_id_listing_status_index (seller_id, listing_status),
    INDEX listings_created_at_index (created_at),
    CONSTRAINT listings_price_positive_check CHECK (price > 0),
    CONSTRAINT listings_condition_rating_check CHECK (condition_rating BETWEEN 1 AND 4),
    CONSTRAINT listings_quantity_status_check CHECK (quantity_available > 0 OR listing_status IN ('sold', 'archived')),
    CONSTRAINT listings_seller_id_foreign FOREIGN KEY (seller_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT listings_category_id_foreign FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE RESTRICT,
    CONSTRAINT listings_subcategory_id_foreign FOREIGN KEY (subcategory_id) REFERENCES subcategories (id) ON DELETE RESTRICT,
    CONSTRAINT listings_subcategory_category_foreign FOREIGN KEY (subcategory_id, category_id) REFERENCES subcategories (id, category_id) ON DELETE RESTRICT,
    CONSTRAINT listings_admin_moderated_by_foreign FOREIGN KEY (admin_moderated_by) REFERENCES admins (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

CREATE TABLE IF NOT EXISTS listing_favorites (
    user_id BIGINT UNSIGNED NOT NULL,
    listing_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, listing_id),
    INDEX listing_favorites_listing_id_index (listing_id),
    CONSTRAINT listing_favorites_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT listing_favorites_listing_id_foreign FOREIGN KEY (listing_id) REFERENCES listings (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS saved_searches (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(100) NOT NULL,
    search_term VARCHAR(100) NULL,
    category_id BIGINT UNSIGNED NULL,
    subcategory_id BIGINT UNSIGNED NULL,
    min_price DECIMAL(10,2) UNSIGNED NULL,
    max_price DECIMAL(10,2) UNSIGNED NULL,
    condition_rating TINYINT UNSIGNED NULL,
    sort ENUM('newest', 'price_asc', 'price_desc') NOT NULL DEFAULT 'newest',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY saved_searches_user_id_name_unique (user_id, name),
    INDEX saved_searches_user_id_created_at_index (user_id, created_at),
    CONSTRAINT saved_searches_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT saved_searches_category_id_foreign FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE SET NULL,
    CONSTRAINT saved_searches_subcategory_id_foreign FOREIGN KEY (subcategory_id) REFERENCES subcategories (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS listing_images (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    listing_id BIGINT UNSIGNED NOT NULL,
    image_url VARCHAR(2048) NOT NULL,
    position SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX listing_images_listing_id_position_index (listing_id, position),
    CONSTRAINT listing_images_listing_id_foreign FOREIGN KEY (listing_id) REFERENCES listings (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

CREATE TABLE IF NOT EXISTS transactions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    listing_id BIGINT UNSIGNED NOT NULL,
    active_listing_id BIGINT UNSIGNED NULL UNIQUE,
    buyer_id BIGINT UNSIGNED NOT NULL,
    seller_id BIGINT UNSIGNED NOT NULL,
    agreed_price DECIMAL(10,2) UNSIGNED NOT NULL,
    idempotency_key VARCHAR(100) NULL UNIQUE,
    transaction_status ENUM('pending_agreement', 'meetup_arranged', 'completed', 'cancelled', 'disputed') NOT NULL DEFAULT 'pending_agreement',
    meetup_date DATE NULL,
    meetup_time TIME NULL,
    meetup_location VARCHAR(255) NULL,
    meetup_location_id BIGINT UNSIGNED NULL,
    meetup_reminder_24h_sent_at TIMESTAMP NULL,
    meetup_reminder_2h_sent_at TIMESTAMP NULL,
    buyer_meetup_confirmed_at TIMESTAMP NULL,
    seller_meetup_confirmed_at TIMESTAMP NULL,
    buyer_completion_confirmed_at TIMESTAMP NULL,
    seller_completion_confirmed_at TIMESTAMP NULL,
    payment_method ENUM('cash', 'bank_transfer', 'e_wallet') NULL,
    buyer_payment_method_confirmed_at TIMESTAMP NULL,
    seller_payment_method_confirmed_at TIMESTAMP NULL,
    buyer_payment_confirmed_at TIMESTAMP NULL,
    seller_payment_confirmed_at TIMESTAMP NULL,
    seller_unlock_requested_at TIMESTAMP NULL,
    buyer_unlock_response_deadline TIMESTAMP NULL,
    cancellation_reason TEXT NULL,
    cancellation_requested_by BIGINT UNSIGNED NULL,
    cancellation_requested_at TIMESTAMP NULL,
    cancellation_request_reason TEXT NULL,
    cancelled_at TIMESTAMP NULL,
    disputed_at TIMESTAMP NULL,
    completed_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    INDEX transactions_listing_id_transaction_status_index (listing_id, transaction_status),
    INDEX transactions_listing_status_completed_at_index (listing_id, transaction_status, completed_at),
    INDEX transactions_buyer_id_transaction_status_created_at_index (buyer_id, transaction_status, created_at),
    INDEX transactions_seller_id_transaction_status_created_at_index (seller_id, transaction_status, created_at),
    INDEX transactions_buyer_updated_id_index (buyer_id, updated_at, id),
    INDEX transactions_seller_updated_id_index (seller_id, updated_at, id),
    INDEX transactions_unlock_deadline_idx (transaction_status, buyer_unlock_response_deadline),
    CONSTRAINT transactions_agreed_price_positive_check CHECK (agreed_price > 0),
    CONSTRAINT transactions_distinct_participants_check CHECK (buyer_id <> seller_id),
    CONSTRAINT transactions_listing_id_foreign FOREIGN KEY (listing_id) REFERENCES listings (id) ON DELETE RESTRICT,
    CONSTRAINT transactions_active_listing_id_foreign FOREIGN KEY (active_listing_id) REFERENCES listings (id) ON DELETE RESTRICT,
    CONSTRAINT transactions_buyer_id_foreign FOREIGN KEY (buyer_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT transactions_seller_id_foreign FOREIGN KEY (seller_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT transactions_cancellation_requested_by_foreign FOREIGN KEY (cancellation_requested_by) REFERENCES users (id),
    CONSTRAINT transactions_meetup_location_id_foreign FOREIGN KEY (meetup_location_id) REFERENCES campus_locations (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_blocks (
    blocker_id BIGINT UNSIGNED NOT NULL,
    blocked_user_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (blocker_id, blocked_user_id),
    INDEX user_blocks_blocked_user_id_index (blocked_user_id),
    CONSTRAINT user_blocks_blocker_id_foreign FOREIGN KEY (blocker_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT user_blocks_blocked_user_id_foreign FOREIGN KEY (blocked_user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT user_blocks_no_self_check CHECK (blocker_id <> blocked_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS conversations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    listing_id BIGINT UNSIGNED NOT NULL,
    buyer_id BIGINT UNSIGNED NOT NULL,
    seller_id BIGINT UNSIGNED NOT NULL,
    transaction_id BIGINT UNSIGNED NULL UNIQUE,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY conversations_listing_id_buyer_id_seller_id_unique (listing_id, buyer_id, seller_id),
    INDEX conversations_buyer_id_updated_at_index (buyer_id, updated_at),
    INDEX conversations_seller_id_updated_at_index (seller_id, updated_at),
    CONSTRAINT conversations_listing_id_foreign FOREIGN KEY (listing_id) REFERENCES listings (id) ON DELETE RESTRICT,
    CONSTRAINT conversations_buyer_id_foreign FOREIGN KEY (buyer_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT conversations_seller_id_foreign FOREIGN KEY (seller_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT conversations_transaction_id_foreign FOREIGN KEY (transaction_id) REFERENCES transactions (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS messages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    conversation_id BIGINT UNSIGNED NOT NULL,
    sender_id BIGINT UNSIGNED NOT NULL,
    message_text TEXT NOT NULL,
    sent_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    read_at TIMESTAMP NULL,
    INDEX messages_conversation_id_sent_at_index (conversation_id, sent_at),
    INDEX messages_sender_id_sent_at_index (sender_id, sent_at),
    INDEX messages_conversation_unread_idx (conversation_id, read_at, sender_id),
    CONSTRAINT messages_conversation_id_foreign FOREIGN KEY (conversation_id) REFERENCES conversations (id) ON DELETE RESTRICT,
    CONSTRAINT messages_sender_id_foreign FOREIGN KEY (sender_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS message_reminder_sends (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    conversation_id BIGINT UNSIGNED NOT NULL,
    message_id BIGINT UNSIGNED NOT NULL,
    sent_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY message_reminder_sends_user_conversation_message_unique (user_id, conversation_id, message_id),
    INDEX message_reminder_sends_user_conversation_sent_at_index (user_id, conversation_id, sent_at),
    CONSTRAINT message_reminder_sends_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT message_reminder_sends_conversation_id_foreign FOREIGN KEY (conversation_id) REFERENCES conversations (id) ON DELETE CASCADE,
    CONSTRAINT message_reminder_sends_message_id_foreign FOREIGN KEY (message_id) REFERENCES messages (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS transaction_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    transaction_id BIGINT UNSIGNED NOT NULL,
    actor_id BIGINT UNSIGNED NULL,
    event_type VARCHAR(100) NOT NULL,
    event_description TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX transaction_events_transaction_id_created_at_index (transaction_id, created_at),
    INDEX transaction_events_actor_id_created_at_index (actor_id, created_at),
    CONSTRAINT transaction_events_transaction_id_foreign FOREIGN KEY (transaction_id) REFERENCES transactions (id) ON DELETE RESTRICT,
    CONSTRAINT transaction_events_actor_id_foreign FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reviews (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    transaction_id BIGINT UNSIGNED NOT NULL,
    reviewer_id BIGINT UNSIGNED NOT NULL,
    reviewed_user_id BIGINT UNSIGNED NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    comment TEXT NULL,
    moderation_status ENUM('visible', 'hidden', 'removed') NOT NULL DEFAULT 'visible',
    moderated_by BIGINT UNSIGNED NULL,
    moderation_reason TEXT NULL,
    moderated_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY reviews_transaction_id_reviewer_id_unique (transaction_id, reviewer_id),
    INDEX reviews_reviewed_user_id_created_at_index (reviewed_user_id, created_at),
    INDEX reviews_reviewed_user_moderation_rating_index (reviewed_user_id, moderation_status, rating, created_at),
    CONSTRAINT reviews_rating_range_check CHECK (rating BETWEEN 1 AND 5),
    CONSTRAINT reviews_distinct_participants_check CHECK (reviewer_id <> reviewed_user_id),
    CONSTRAINT reviews_transaction_id_foreign FOREIGN KEY (transaction_id) REFERENCES transactions (id) ON DELETE RESTRICT,
    CONSTRAINT reviews_reviewer_id_foreign FOREIGN KEY (reviewer_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT reviews_reviewed_user_id_foreign FOREIGN KEY (reviewed_user_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT reviews_moderated_by_foreign FOREIGN KEY (moderated_by) REFERENCES admins (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

CREATE TABLE IF NOT EXISTS reports (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    reporter_id BIGINT UNSIGNED NOT NULL,
    reported_user_id BIGINT UNSIGNED NULL,
    listing_id BIGINT UNSIGNED NULL,
    transaction_id BIGINT UNSIGNED NULL,
    reason VARCHAR(150) NOT NULL,
    description TEXT NOT NULL,
    evidence_path VARCHAR(500) NULL,
    is_transaction_dispute BOOLEAN NOT NULL DEFAULT FALSE,
    report_status ENUM('pending', 'in_review', 'resolved', 'dismissed') NOT NULL DEFAULT 'pending',
    resolution_notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL,
    INDEX reports_report_status_created_at_index (report_status, created_at),
    INDEX reports_reported_user_id_report_status_index (reported_user_id, report_status),
    INDEX reports_transaction_status_created_index (transaction_id, report_status, created_at),
    CONSTRAINT reports_reporter_id_foreign FOREIGN KEY (reporter_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT reports_reported_user_id_foreign FOREIGN KEY (reported_user_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT reports_listing_id_foreign FOREIGN KEY (listing_id) REFERENCES listings (id) ON DELETE RESTRICT,
    CONSTRAINT reports_transaction_id_foreign FOREIGN KEY (transaction_id) REFERENCES transactions (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    notification_type VARCHAR(100) NOT NULL,
    message TEXT NOT NULL,
    action_url VARCHAR(255) NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    read_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX notifications_user_id_is_read_created_at_index (user_id, is_read, created_at),
    INDEX notifications_user_id_created_at_id_index (user_id, created_at, id),
    CONSTRAINT notifications_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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

CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    admin_id BIGINT UNSIGNED NOT NULL,
    action VARCHAR(150) NOT NULL,
    target_type VARCHAR(100) NOT NULL,
    target_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX audit_logs_target_type_target_id_index (target_type, target_id),
    INDEX audit_logs_admin_id_created_at_index (admin_id, created_at),
    CONSTRAINT audit_logs_admin_id_foreign FOREIGN KEY (admin_id) REFERENCES admins (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS platform_settings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) NOT NULL UNIQUE,
    setting_value TEXT NOT NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT platform_settings_updated_by_foreign FOREIGN KEY (updated_by) REFERENCES admins (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO platform_settings (setting_key, setting_value, created_at, updated_at)
VALUES ('seller_unlock_response_hours', '24', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP),
       ('cancellation_response_hours', '24', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
ON DUPLICATE KEY UPDATE id = id;

CREATE TABLE IF NOT EXISTS verification_attempts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    verification_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    attempt_number SMALLINT UNSIGNED NOT NULL,
    cor_file_path VARCHAR(1024) NOT NULL,
    submission_status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    submitted_at TIMESTAMP NOT NULL,
    reviewed_at TIMESTAMP NULL,
    reviewed_by BIGINT UNSIGNED NULL,
    rejection_reason TEXT NULL,
    admin_notes TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY verification_attempts_verification_id_attempt_number_unique (verification_id, attempt_number),
    INDEX verification_attempts_submission_status_submitted_at_index (submission_status, submitted_at),
    INDEX verification_attempts_user_year_attempt_idx (user_id, academic_year_id, attempt_number),
    CONSTRAINT verification_attempts_verification_id_foreign FOREIGN KEY (verification_id) REFERENCES verifications (id) ON DELETE RESTRICT,
    CONSTRAINT verification_attempts_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT verification_attempts_academic_year_id_foreign FOREIGN KEY (academic_year_id) REFERENCES academic_years (id) ON DELETE RESTRICT,
    CONSTRAINT verification_attempts_reviewed_by_foreign FOREIGN KEY (reviewed_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE verifications
    ADD CONSTRAINT verifications_current_attempt_id_foreign
    FOREIGN KEY (current_attempt_id) REFERENCES verification_attempts (id) ON DELETE RESTRICT;

CREATE TABLE IF NOT EXISTS transaction_history_hides (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    transaction_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY transaction_history_hides_user_id_transaction_id_unique (user_id, transaction_id),
    CONSTRAINT transaction_history_hides_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT transaction_history_hides_transaction_id_foreign FOREIGN KEY (transaction_id) REFERENCES transactions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DELIMITER $$

CREATE TRIGGER academic_years_no_overlap_insert
BEFORE INSERT ON academic_years
FOR EACH ROW
BEGIN
    IF NEW.start_date > NEW.end_date OR EXISTS (
        SELECT 1 FROM academic_years
        WHERE NEW.start_date <= end_date AND NEW.end_date >= start_date
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Academic year dates cannot overlap or be reversed';
    END IF;
END$$

CREATE TRIGGER academic_years_no_overlap_update
BEFORE UPDATE ON academic_years
FOR EACH ROW
BEGIN
    IF NEW.start_date > NEW.end_date OR EXISTS (
        SELECT 1 FROM academic_years
        WHERE id <> NEW.id AND NEW.start_date <= end_date AND NEW.end_date >= start_date
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Academic year dates cannot overlap or be reversed';
    END IF;
END$$

CREATE TRIGGER conversations_validate_participants_insert
BEFORE INSERT ON conversations
FOR EACH ROW
BEGIN
    IF NEW.buyer_id = NEW.seller_id OR NOT EXISTS (
        SELECT 1 FROM listings WHERE id = NEW.listing_id AND seller_id = NEW.seller_id
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Conversation participants must be distinct and match the listing seller';
    END IF;
END$$

CREATE TRIGGER conversations_validate_participants_update
BEFORE UPDATE ON conversations
FOR EACH ROW
BEGIN
    IF NEW.buyer_id = NEW.seller_id OR NOT EXISTS (
        SELECT 1 FROM listings WHERE id = NEW.listing_id AND seller_id = NEW.seller_id
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Conversation participants must be distinct and match the listing seller';
    END IF;
END$$

CREATE TRIGGER messages_validate_sender_insert
BEFORE INSERT ON messages
FOR EACH ROW
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM conversations
        WHERE id = NEW.conversation_id AND NEW.sender_id IN (buyer_id, seller_id)
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Message sender must belong to the conversation';
    END IF;
END$$

CREATE TRIGGER messages_validate_sender_update
BEFORE UPDATE ON messages
FOR EACH ROW
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM conversations
        WHERE id = NEW.conversation_id AND NEW.sender_id IN (buyer_id, seller_id)
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Message sender must belong to the conversation';
    END IF;
END$$

CREATE TRIGGER listings_validate_values_insert
BEFORE INSERT ON listings
FOR EACH ROW
BEGIN
    IF NEW.price <= 0 OR NEW.condition_rating NOT BETWEEN 1 AND 4 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Listing price and condition rating are invalid';
    END IF;
END$$

CREATE TRIGGER listings_validate_values_update
BEFORE UPDATE ON listings
FOR EACH ROW
BEGIN
    IF NEW.price <= 0 OR NEW.condition_rating NOT BETWEEN 1 AND 4 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Listing price and condition rating are invalid';
    END IF;
END$$

CREATE TRIGGER reviews_validate_values_insert
BEFORE INSERT ON reviews
FOR EACH ROW
BEGIN
    IF NEW.rating NOT BETWEEN 1 AND 5 OR NEW.reviewer_id = NEW.reviewed_user_id THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Review rating or participants are invalid';
    END IF;
END$$

CREATE TRIGGER reviews_validate_values_update
BEFORE UPDATE ON reviews
FOR EACH ROW
BEGIN
    IF NEW.rating NOT BETWEEN 1 AND 5 OR NEW.reviewer_id = NEW.reviewed_user_id THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Review rating or participants are invalid';
    END IF;
END$$

CREATE TRIGGER transactions_validate_claim_insert
BEFORE INSERT ON transactions
FOR EACH ROW
BEGIN
    IF NEW.buyer_id = NEW.seller_id
        OR NOT EXISTS (SELECT 1 FROM listings WHERE id = NEW.listing_id AND seller_id = NEW.seller_id)
        OR NEW.agreed_price <> (SELECT price FROM listings WHERE id = NEW.listing_id)
        OR NEW.transaction_status <> 'pending_agreement'
        OR (NEW.transaction_status IN ('pending_agreement', 'meetup_arranged', 'disputed')
            AND (NEW.active_listing_id IS NULL OR NEW.active_listing_id <> NEW.listing_id))
        OR (NEW.transaction_status IN ('completed', 'cancelled') AND NEW.active_listing_id IS NOT NULL)
        OR (NEW.transaction_status IN ('meetup_arranged', 'completed') AND
            (NEW.meetup_date IS NULL OR NEW.meetup_time IS NULL OR NEW.meetup_location IS NULL
             OR NEW.buyer_meetup_confirmed_at IS NULL OR NEW.seller_meetup_confirmed_at IS NULL))
        OR (NEW.transaction_status = 'completed' AND
            (NEW.buyer_completion_confirmed_at IS NULL OR NEW.seller_completion_confirmed_at IS NULL OR NEW.completed_at IS NULL
             OR NEW.payment_method IS NULL OR NEW.buyer_payment_method_confirmed_at IS NULL
             OR NEW.seller_payment_method_confirmed_at IS NULL OR NEW.buyer_payment_confirmed_at IS NULL
             OR NEW.seller_payment_confirmed_at IS NULL))
        OR (NEW.transaction_status = 'cancelled' AND
            (NEW.cancellation_reason IS NULL OR TRIM(NEW.cancellation_reason) = ''))
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Transaction state, confirmations, participants, or listing claim are invalid';
    END IF;
END$$

CREATE TRIGGER transactions_validate_claim_update
BEFORE UPDATE ON transactions
FOR EACH ROW
BEGIN
    IF NEW.buyer_id = NEW.seller_id
        OR NOT EXISTS (SELECT 1 FROM listings WHERE id = NEW.listing_id AND seller_id = NEW.seller_id)
        OR (OLD.transaction_status <> NEW.transaction_status AND NOT (
            (OLD.transaction_status = 'pending_agreement' AND NEW.transaction_status IN ('meetup_arranged', 'cancelled'))
            OR (OLD.transaction_status = 'meetup_arranged' AND NEW.transaction_status IN ('pending_agreement', 'completed', 'cancelled', 'disputed'))
            OR (OLD.transaction_status = 'disputed' AND NEW.transaction_status IN ('meetup_arranged', 'cancelled'))
        ))
        OR (NEW.transaction_status IN ('pending_agreement', 'meetup_arranged', 'disputed')
            AND (NEW.active_listing_id IS NULL OR NEW.active_listing_id <> NEW.listing_id))
        OR (NEW.transaction_status IN ('completed', 'cancelled') AND NEW.active_listing_id IS NOT NULL)
        OR (NEW.transaction_status IN ('meetup_arranged', 'completed') AND
            (NEW.meetup_date IS NULL OR NEW.meetup_time IS NULL OR NEW.meetup_location IS NULL
             OR NEW.buyer_meetup_confirmed_at IS NULL OR NEW.seller_meetup_confirmed_at IS NULL))
        OR (NEW.transaction_status = 'completed' AND
            (NEW.buyer_completion_confirmed_at IS NULL OR NEW.seller_completion_confirmed_at IS NULL OR NEW.completed_at IS NULL))
        OR (OLD.transaction_status <> 'completed' AND NEW.transaction_status = 'completed' AND
            (NEW.payment_method IS NULL OR NEW.buyer_payment_method_confirmed_at IS NULL
             OR NEW.seller_payment_method_confirmed_at IS NULL OR NEW.buyer_payment_confirmed_at IS NULL
             OR NEW.seller_payment_confirmed_at IS NULL))
        OR (NEW.transaction_status = 'cancelled' AND
            (NEW.cancellation_reason IS NULL OR TRIM(NEW.cancellation_reason) = ''))
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Transaction state, confirmations, participants, or listing claim are invalid';
    END IF;
END$$

DELIMITER ;

CREATE OR REPLACE VIEW v_verified_available_listings AS
SELECT
    l.id AS listing_id,
    l.title,
    l.price,
    l.quantity_available,
    l.condition_rating,
    l.listing_status,
    l.created_at,
    c.id AS category_id,
    c.category_name,
    sc.id AS subcategory_id,
    sc.subcategory_name,
    u.id AS seller_id,
    u.first_name AS seller_first_name,
    u.last_name AS seller_last_name,
    u.college AS seller_college,
    u.course AS seller_course,
    (
        SELECT li.image_url
        FROM listing_images AS li
        WHERE li.listing_id = l.id
        ORDER BY li.position ASC, li.id ASC
        LIMIT 1
    ) AS primary_image_url
FROM listings AS l
INNER JOIN users AS u ON u.id = l.seller_id
INNER JOIN categories AS c ON c.id = l.category_id
LEFT JOIN subcategories AS sc ON sc.id = l.subcategory_id
INNER JOIN verifications AS v ON v.user_id = u.id AND v.submission_status = 'approved'
INNER JOIN academic_years AS ay ON ay.id = v.academic_year_id AND ay.is_current = 1
WHERE l.listing_status = 'available'
  AND l.quantity_available > 0
  AND u.account_status = 'active'
  AND u.email_verified_at IS NOT NULL;

CREATE OR REPLACE VIEW v_seller_reputation_summary AS
SELECT
    u.id AS user_id,
    u.first_name,
    u.last_name,
    u.account_status,
    COALESCE(sales.completed_sales_count, 0) AS completed_sales_count,
    COALESCE(sales.cancelled_transactions_count, 0) AS cancelled_transactions_count,
    COALESCE(rev.visible_review_count, 0) AS visible_review_count,
    rev.average_rating,
    COALESCE(rep.open_report_count, 0) AS open_report_count
FROM users AS u
LEFT JOIN (
    SELECT
        seller_id,
        SUM(CASE WHEN transaction_status = 'completed' THEN 1 ELSE 0 END) AS completed_sales_count,
        SUM(CASE WHEN transaction_status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_transactions_count
    FROM transactions
    GROUP BY seller_id
) AS sales ON sales.seller_id = u.id
LEFT JOIN (
    SELECT
        reviewed_user_id,
        COUNT(*) AS visible_review_count,
        ROUND(AVG(rating), 2) AS average_rating
    FROM reviews
    WHERE moderation_status = 'visible'
    GROUP BY reviewed_user_id
) AS rev ON rev.reviewed_user_id = u.id
LEFT JOIN (
    SELECT
        reported_user_id,
        COUNT(*) AS open_report_count
    FROM reports
    WHERE report_status IN ('pending', 'in_review')
      AND reported_user_id IS NOT NULL
    GROUP BY reported_user_id
) AS rep ON rep.reported_user_id = u.id;

CREATE OR REPLACE VIEW v_transaction_overview AS
SELECT
    t.id AS transaction_id,
    t.listing_id,
    l.title AS listing_title,
    t.agreed_price,
    t.transaction_status,
    t.payment_method,
    t.meetup_date,
    t.meetup_time,
    COALESCE(cl.name, t.meetup_location) AS resolved_meetup_location,
    cl.zone AS meetup_zone,
    t.buyer_id,
    CONCAT(buyer.first_name, ' ', buyer.last_name) AS buyer_name,
    t.seller_id,
    CONCAT(seller.first_name, ' ', seller.last_name) AS seller_name,
    t.completed_at,
    t.cancelled_at,
    t.disputed_at,
    t.created_at
FROM transactions AS t
INNER JOIN listings AS l ON l.id = t.listing_id
INNER JOIN users AS buyer ON buyer.id = t.buyer_id
INNER JOIN users AS seller ON seller.id = t.seller_id
LEFT JOIN campus_locations AS cl ON cl.id = t.meetup_location_id;

CREATE OR REPLACE VIEW v_open_moderation_queue AS
SELECT
    r.id AS report_id,
    r.report_status,
    r.is_transaction_dispute,
    r.reason,
    r.created_at,
    reporter.id AS reporter_id,
    CONCAT(reporter.first_name, ' ', reporter.last_name) AS reporter_name,
    r.reported_user_id,
    CONCAT(reported.first_name, ' ', reported.last_name) AS reported_user_name,
    r.listing_id,
    l.title AS listing_title,
    r.transaction_id,
    t.transaction_status
FROM reports AS r
INNER JOIN users AS reporter ON reporter.id = r.reporter_id
LEFT JOIN users AS reported ON reported.id = r.reported_user_id
LEFT JOIN listings AS l ON l.id = r.listing_id
LEFT JOIN transactions AS t ON t.id = r.transaction_id
WHERE r.report_status IN ('pending', 'in_review');

