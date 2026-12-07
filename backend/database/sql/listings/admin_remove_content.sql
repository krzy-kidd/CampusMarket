UPDATE listings
SET listing_status = 'archived',
    admin_moderation_reason = :reason,
    admin_moderated_at = COALESCE(admin_moderated_at, :moderated_at),
    admin_moderated_by = COALESCE(admin_moderated_by, :admin_id),
    admin_content_deletion_started_at = COALESCE(admin_content_deletion_started_at, :started_at),
    admin_report_review_hidden_at = NULL,
    updated_at = CURRENT_TIMESTAMP
WHERE id = :listing_id
  AND admin_content_deleted_at IS NULL;
