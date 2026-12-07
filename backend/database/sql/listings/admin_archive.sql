UPDATE listings
SET listing_status = 'archived',
    admin_moderation_reason = :reason,
    admin_moderated_at = :moderated_at,
    admin_moderated_by = :admin_id,
    admin_report_review_hidden_at = NULL,
    updated_at = CURRENT_TIMESTAMP
WHERE id = :listing_id;
