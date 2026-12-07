UPDATE listings
SET listing_status = 'available',
    admin_report_review_hidden_at = NULL,
    updated_at = CURRENT_TIMESTAMP
WHERE id = :listing_id
  AND listing_status = 'archived'
  AND admin_report_review_hidden_at IS NOT NULL
  AND admin_moderated_at IS NULL
  AND admin_content_deleted_at IS NULL
  AND quantity_available > 0;
