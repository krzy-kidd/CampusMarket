UPDATE listings
SET listing_status = 'available',
    admin_moderation_reason = NULL,
    admin_moderated_at = NULL,
    admin_moderated_by = NULL,
    admin_report_review_hidden_at = NULL,
    updated_at = CURRENT_TIMESTAMP
WHERE id = :listing_id
  AND listing_status = 'archived'
  AND (admin_moderated_at IS NOT NULL OR admin_report_review_hidden_at IS NOT NULL);
