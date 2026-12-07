-- Add student favorites and saved marketplace searches.
-- Select the intended database before running this file.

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
