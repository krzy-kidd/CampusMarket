-- Apply once to an existing database after backing up the listings table.
-- Guarantees at the database level that a listing's subcategory belongs to
-- its category. Fresh installs already get this from mysql_schema.sql.
-- Existing rows must satisfy the constraint (the application has enforced
-- this rule in listings validation); fix any mismatched rows before running.

ALTER TABLE subcategories
    ADD UNIQUE KEY subcategories_id_category_id_unique (id, category_id);

ALTER TABLE listings
    ADD CONSTRAINT listings_subcategory_category_foreign
        FOREIGN KEY (subcategory_id, category_id)
        REFERENCES subcategories (id, category_id) ON DELETE RESTRICT;
