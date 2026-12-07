UPDATE listings
SET listing_status = 'archived',
    admin_report_review_hidden_at = :hidden_at,
    updated_at = CURRENT_TIMESTAMP
WHERE id = :listing_id
  AND listing_status = 'available'
  AND admin_moderated_at IS NULL
  AND admin_content_deleted_at IS NULL;
