-- RECREO MySQL Workbench EER Diagram DDL Script
-- Pure table/constraint DDL for: File -> Import -> Reverse Engineer MySQL Create Script...
-- Derived from backend/database/mysql_schema.sql (27 domain tables, without DML inserts, triggers, or framework utility tables).

CREATE SCHEMA IF NOT EXISTS recreo
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE recreo;

CREATE TABLE IF NOT EXISTS users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    email VARCHAR(255) NOT NULL,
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
    PRIMARY KEY (id),
    UNIQUE KEY users_email_unique (email),
    INDEX users_created_at_index (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admins (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    role ENUM('verification_admin', 'super_admin') NOT NULL,
    account_status ENUM('active', 'deactivated') NOT NULL DEFAULT 'active',
    mfa_secret TEXT NULL,
    mfa_recovery_codes JSON NULL,
    mfa_enabled_at TIMESTAMP NULL,
    active_super_admin_guard TINYINT UNSIGNED GENERATED ALWAYS AS
      (CASE WHEN role = 'super_admin' AND account_status = 'active' THEN 1 ELSE NULL END) STORED,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY admins_user_id_unique (user_id),
    UNIQUE KEY admins_active_super_admin_guard_unique (active_super_admin_guard),
    CONSTRAINT admins_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academic_years (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    academic_year VARCHAR(20) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    is_current TINYINT(1) NOT NULL DEFAULT 0,
    current_year_guard TINYINT UNSIGNED GENERATED ALWAYS AS
      (CASE WHEN is_current = 1 THEN 1 ELSE NULL END) STORED,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY academic_years_academic_year_unique (academic_year),
    UNIQUE KEY academic_years_current_year_guard_unique (current_year_guard)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS verifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    academic_year_id BIGINT UNSIGNED NOT NULL,
    cor_file_path VARCHAR(1024) NOT NULL,
    submission_status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    submitted_at TIMESTAMP NOT NULL,
    reviewed_at TIMESTAMP NULL,
    reviewed_by BIGINT UNSIGNED NULL,
    current_attempt_id BIGINT UNSIGNED NULL,
    rejection_reason TEXT NULL,
    admin_notes TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY verifications_current_attempt_id_unique (current_attempt_id),
    UNIQUE KEY verifications_user_id_academic_year_id_unique (user_id, academic_year_id),
    INDEX verifications_submission_status_submitted_at_index (submission_status, submitted_at),
    INDEX verifications_year_status_user_index (academic_year_id, submission_status, user_id),
    CONSTRAINT verifications_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT verifications_academic_year_id_foreign FOREIGN KEY (academic_year_id) REFERENCES academic_years (id) ON DELETE RESTRICT,
    CONSTRAINT verifications_reviewed_by_foreign FOREIGN KEY (reviewed_by) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS verification_attempts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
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
    PRIMARY KEY (id),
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

CREATE TABLE IF NOT EXISTS categories (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_name VARCHAR(150) NOT NULL,
    description TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY categories_category_name_unique (category_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subcategories (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_id BIGINT UNSIGNED NOT NULL,
    subcategory_name VARCHAR(150) NOT NULL,
    description TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY subcategories_category_id_subcategory_name_unique (category_id, subcategory_name),
    UNIQUE KEY subcategories_id_category_id_unique (id, category_id),
    CONSTRAINT subcategories_category_id_foreign FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS listings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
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
    PRIMARY KEY (id),
    INDEX listings_listing_status_created_at_index (listing_status, created_at),
    INDEX listings_category_id_listing_status_index (category_id, listing_status),
    INDEX listings_subcategory_id_listing_status_index (subcategory_id, listing_status),
    INDEX listings_seller_id_listing_status_index (seller_id, listing_status),
    INDEX listings_created_at_index (created_at),
    CONSTRAINT listings_seller_id_foreign FOREIGN KEY (seller_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT listings_category_id_foreign FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE RESTRICT,
    CONSTRAINT listings_subcategory_id_foreign FOREIGN KEY (subcategory_id) REFERENCES subcategories (id) ON DELETE RESTRICT,
    CONSTRAINT listings_subcategory_category_foreign FOREIGN KEY (subcategory_id, category_id) REFERENCES subcategories (id, category_id) ON DELETE RESTRICT,
    CONSTRAINT listings_admin_moderated_by_foreign FOREIGN KEY (admin_moderated_by) REFERENCES admins (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS listing_moderation_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    listing_id BIGINT UNSIGNED NOT NULL,
    admin_id BIGINT UNSIGNED NOT NULL,
    action ENUM('archived', 'restored') NOT NULL,
    reason TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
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
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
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
    PRIMARY KEY (id),
    UNIQUE KEY saved_searches_user_id_name_unique (user_id, name),
    INDEX saved_searches_user_id_created_at_index (user_id, created_at),
    CONSTRAINT saved_searches_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT saved_searches_category_id_foreign FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE SET NULL,
    CONSTRAINT saved_searches_subcategory_id_foreign FOREIGN KEY (subcategory_id) REFERENCES subcategories (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS listing_images (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    listing_id BIGINT UNSIGNED NOT NULL,
    image_url VARCHAR(2048) NOT NULL,
    position SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX listing_images_listing_id_position_index (listing_id, position),
    CONSTRAINT listing_images_listing_id_foreign FOREIGN KEY (listing_id) REFERENCES listings (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS campus_locations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    zone VARCHAR(100) NOT NULL,
    description VARCHAR(500) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY campus_locations_name_unique (name),
    INDEX campus_locations_is_active_zone_name_index (is_active, zone, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS transactions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    listing_id BIGINT UNSIGNED NOT NULL,
    active_listing_id BIGINT UNSIGNED NULL,
    buyer_id BIGINT UNSIGNED NOT NULL,
    seller_id BIGINT UNSIGNED NOT NULL,
    agreed_price DECIMAL(10,2) UNSIGNED NOT NULL,
    idempotency_key VARCHAR(100) NULL,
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
    PRIMARY KEY (id),
    UNIQUE KEY transactions_active_listing_id_unique (active_listing_id),
    UNIQUE KEY transactions_idempotency_key_unique (idempotency_key),
    INDEX transactions_listing_id_transaction_status_index (listing_id, transaction_status),
    INDEX transactions_listing_status_completed_at_index (listing_id, transaction_status, completed_at),
    INDEX transactions_buyer_id_transaction_status_created_at_index (buyer_id, transaction_status, created_at),
    INDEX transactions_seller_id_transaction_status_created_at_index (seller_id, transaction_status, created_at),
    INDEX transactions_buyer_updated_id_index (buyer_id, updated_at, id),
    INDEX transactions_seller_updated_id_index (seller_id, updated_at, id),
    INDEX transactions_unlock_deadline_idx (transaction_status, buyer_unlock_response_deadline),
    CONSTRAINT transactions_listing_id_foreign FOREIGN KEY (listing_id) REFERENCES listings (id) ON DELETE RESTRICT,
    CONSTRAINT transactions_active_listing_id_foreign FOREIGN KEY (active_listing_id) REFERENCES listings (id) ON DELETE RESTRICT,
    CONSTRAINT transactions_buyer_id_foreign FOREIGN KEY (buyer_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT transactions_seller_id_foreign FOREIGN KEY (seller_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT transactions_cancellation_requested_by_foreign FOREIGN KEY (cancellation_requested_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT transactions_meetup_location_id_foreign FOREIGN KEY (meetup_location_id) REFERENCES campus_locations (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS user_blocks (
    blocker_id BIGINT UNSIGNED NOT NULL,
    blocked_user_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (blocker_id, blocked_user_id),
    INDEX user_blocks_blocked_user_id_index (blocked_user_id),
    CONSTRAINT user_blocks_blocker_id_foreign FOREIGN KEY (blocker_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT user_blocks_blocked_user_id_foreign FOREIGN KEY (blocked_user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS conversations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    listing_id BIGINT UNSIGNED NOT NULL,
    buyer_id BIGINT UNSIGNED NOT NULL,
    seller_id BIGINT UNSIGNED NOT NULL,
    transaction_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY conversations_transaction_id_unique (transaction_id),
    UNIQUE KEY conversations_listing_id_buyer_id_seller_id_unique (listing_id, buyer_id, seller_id),
    INDEX conversations_buyer_id_updated_at_index (buyer_id, updated_at),
    INDEX conversations_seller_id_updated_at_index (seller_id, updated_at),
    CONSTRAINT conversations_listing_id_foreign FOREIGN KEY (listing_id) REFERENCES listings (id) ON DELETE RESTRICT,
    CONSTRAINT conversations_buyer_id_foreign FOREIGN KEY (buyer_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT conversations_seller_id_foreign FOREIGN KEY (seller_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT conversations_transaction_id_foreign FOREIGN KEY (transaction_id) REFERENCES transactions (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS messages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conversation_id BIGINT UNSIGNED NOT NULL,
    sender_id BIGINT UNSIGNED NOT NULL,
    message_text TEXT NOT NULL,
    sent_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    read_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    INDEX messages_conversation_id_sent_at_index (conversation_id, sent_at),
    INDEX messages_sender_id_sent_at_index (sender_id, sent_at),
    INDEX messages_conversation_unread_idx (conversation_id, read_at, sender_id),
    CONSTRAINT messages_conversation_id_foreign FOREIGN KEY (conversation_id) REFERENCES conversations (id) ON DELETE RESTRICT,
    CONSTRAINT messages_sender_id_foreign FOREIGN KEY (sender_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS message_reminder_sends (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    conversation_id BIGINT UNSIGNED NOT NULL,
    message_id BIGINT UNSIGNED NOT NULL,
    sent_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY message_reminder_sends_user_conversation_message_unique (user_id, conversation_id, message_id),
    INDEX message_reminder_sends_user_conversation_sent_at_index (user_id, conversation_id, sent_at),
    CONSTRAINT message_reminder_sends_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT message_reminder_sends_conversation_id_foreign FOREIGN KEY (conversation_id) REFERENCES conversations (id) ON DELETE CASCADE,
    CONSTRAINT message_reminder_sends_message_id_foreign FOREIGN KEY (message_id) REFERENCES messages (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS transaction_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    transaction_id BIGINT UNSIGNED NOT NULL,
    actor_id BIGINT UNSIGNED NULL,
    event_type VARCHAR(100) NOT NULL,
    event_description TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX transaction_events_transaction_id_created_at_index (transaction_id, created_at),
    INDEX transaction_events_actor_id_created_at_index (actor_id, created_at),
    CONSTRAINT transaction_events_transaction_id_foreign FOREIGN KEY (transaction_id) REFERENCES transactions (id) ON DELETE RESTRICT,
    CONSTRAINT transaction_events_actor_id_foreign FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS transaction_history_hides (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    transaction_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY transaction_history_hides_user_id_transaction_id_unique (user_id, transaction_id),
    CONSTRAINT transaction_history_hides_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT transaction_history_hides_transaction_id_foreign FOREIGN KEY (transaction_id) REFERENCES transactions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reviews (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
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
    PRIMARY KEY (id),
    UNIQUE KEY reviews_transaction_id_reviewer_id_unique (transaction_id, reviewer_id),
    INDEX reviews_reviewed_user_id_created_at_index (reviewed_user_id, created_at),
    INDEX reviews_reviewed_user_moderation_rating_index (reviewed_user_id, moderation_status, rating, created_at),
    CONSTRAINT reviews_transaction_id_foreign FOREIGN KEY (transaction_id) REFERENCES transactions (id) ON DELETE RESTRICT,
    CONSTRAINT reviews_reviewer_id_foreign FOREIGN KEY (reviewer_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT reviews_reviewed_user_id_foreign FOREIGN KEY (reviewed_user_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT reviews_moderated_by_foreign FOREIGN KEY (moderated_by) REFERENCES admins (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS review_moderation_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    review_id BIGINT UNSIGNED NOT NULL,
    admin_id BIGINT UNSIGNED NOT NULL,
    action ENUM('hidden', 'removed', 'restored') NOT NULL,
    reason TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX review_moderation_history_review_id_created_at_index (review_id, created_at),
    CONSTRAINT review_moderation_history_review_id_foreign FOREIGN KEY (review_id) REFERENCES reviews (id) ON DELETE RESTRICT,
    CONSTRAINT review_moderation_history_admin_id_foreign FOREIGN KEY (admin_id) REFERENCES admins (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reports (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    reporter_id BIGINT UNSIGNED NOT NULL,
    reported_user_id BIGINT UNSIGNED NULL,
    listing_id BIGINT UNSIGNED NULL,
    transaction_id BIGINT UNSIGNED NULL,
    reason VARCHAR(150) NOT NULL,
    description TEXT NOT NULL,
    evidence_path VARCHAR(500) NULL,
    is_transaction_dispute TINYINT(1) NOT NULL DEFAULT 0,
    report_status ENUM('pending', 'in_review', 'resolved', 'dismissed') NOT NULL DEFAULT 'pending',
    resolution_notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    INDEX reports_report_status_created_at_index (report_status, created_at),
    INDEX reports_reported_user_id_report_status_index (reported_user_id, report_status),
    INDEX reports_transaction_status_created_index (transaction_id, report_status, created_at),
    CONSTRAINT reports_reporter_id_foreign FOREIGN KEY (reporter_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT reports_reported_user_id_foreign FOREIGN KEY (reported_user_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT reports_listing_id_foreign FOREIGN KEY (listing_id) REFERENCES listings (id) ON DELETE RESTRICT,
    CONSTRAINT reports_transaction_id_foreign FOREIGN KEY (transaction_id) REFERENCES transactions (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    notification_type VARCHAR(100) NOT NULL,
    message TEXT NOT NULL,
    action_url VARCHAR(255) NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    read_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX notifications_user_id_is_read_created_at_index (user_id, is_read, created_at),
    INDEX notifications_user_id_created_at_id_index (user_id, created_at, id),
    CONSTRAINT notifications_user_id_foreign FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_notices (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sender_id BIGINT UNSIGNED NOT NULL,
    recipient_id BIGINT UNSIGNED NOT NULL,
    subject VARCHAR(150) NOT NULL,
    body TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX admin_notices_recipient_id_created_at_index (recipient_id, created_at),
    INDEX admin_notices_sender_id_created_at_index (sender_id, created_at),
    CONSTRAINT admin_notices_sender_id_foreign FOREIGN KEY (sender_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT admin_notices_recipient_id_foreign FOREIGN KEY (recipient_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    admin_id BIGINT UNSIGNED NOT NULL,
    action VARCHAR(150) NOT NULL,
    target_type VARCHAR(100) NOT NULL,
    target_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX audit_logs_target_type_target_id_index (target_type, target_id),
    INDEX audit_logs_admin_id_created_at_index (admin_id, created_at),
    CONSTRAINT audit_logs_admin_id_foreign FOREIGN KEY (admin_id) REFERENCES admins (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS platform_settings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    setting_key VARCHAR(100) NOT NULL,
    setting_value TEXT NOT NULL,
    updated_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY platform_settings_setting_key_unique (setting_key),
    CONSTRAINT platform_settings_updated_by_foreign FOREIGN KEY (updated_by) REFERENCES admins (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
