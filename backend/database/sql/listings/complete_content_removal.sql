UPDATE listings
SET admin_content_deleted_at = :content_deleted_at,
    updated_at = CURRENT_TIMESTAMP
WHERE id = :listing_id
  AND admin_content_deletion_started_at IS NOT NULL
  AND admin_content_deleted_at IS NULL;
