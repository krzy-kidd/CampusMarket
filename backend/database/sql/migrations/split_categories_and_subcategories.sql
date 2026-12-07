-- Run once against an existing MySQL database that still stores both levels
-- in categories.parent_category_id. Back up the database before applying.

CREATE TABLE subcategories (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    category_id BIGINT UNSIGNED NOT NULL,
    subcategory_name VARCHAR(150) NOT NULL,
    description TEXT NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY subcategories_category_id_subcategory_name_unique (category_id, subcategory_name),
    CONSTRAINT subcategories_category_id_foreign FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE listings
    ADD COLUMN subcategory_id BIGINT UNSIGNED NULL AFTER category_id,
    ADD INDEX listings_subcategory_id_listing_status_index (subcategory_id, listing_status);

-- Keep each old child row's ID as the new subcategory ID so existing listing
-- references can be translated without a temporary ID mapping table.
INSERT INTO subcategories (id, category_id, subcategory_name, description, created_at, updated_at)
SELECT id, parent_category_id, category_name, description, created_at, updated_at
FROM categories
WHERE parent_category_id IS NOT NULL;

UPDATE listings AS l
JOIN categories AS old_subcategory ON old_subcategory.id = l.category_id
SET l.subcategory_id = old_subcategory.id,
    l.category_id = old_subcategory.parent_category_id
WHERE old_subcategory.parent_category_id IS NOT NULL;

ALTER TABLE listings
    ADD CONSTRAINT listings_subcategory_id_foreign
    FOREIGN KEY (subcategory_id) REFERENCES subcategories (id) ON DELETE RESTRICT;

DELETE FROM categories WHERE parent_category_id IS NOT NULL;

ALTER TABLE categories
    DROP FOREIGN KEY categories_parent_category_id_foreign,
    DROP INDEX categories_parent_category_id_category_name_unique,
    DROP COLUMN parent_category_id;
