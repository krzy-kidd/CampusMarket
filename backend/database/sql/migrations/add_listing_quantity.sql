-- Apply once to an existing database after backing up the listings table.
-- Existing available listings start with one unit; sold listings have none.

ALTER TABLE listings
    ADD COLUMN quantity_available SMALLINT UNSIGNED NOT NULL DEFAULT 1 AFTER price,
    ADD CONSTRAINT listings_quantity_status_check
        CHECK (quantity_available > 0 OR listing_status IN ('sold', 'archived'));

UPDATE listings
SET quantity_available = 0
WHERE listing_status = 'sold';
