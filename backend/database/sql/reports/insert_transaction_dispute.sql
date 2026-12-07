INSERT INTO reports (
    reporter_id,
    reported_user_id,
    listing_id,
    transaction_id,
    reason,
    description,
    evidence_path,
    is_transaction_dispute,
    report_status,
    created_at,
    updated_at
)
VALUES (
    :reporter_id,
    :reported_user_id,
    :listing_id,
    :transaction_id,
    :reason,
    :description,
    :evidence_path,
    TRUE,
    'pending',
    CURRENT_TIMESTAMP,
    CURRENT_TIMESTAMP
);
