INSERT IGNORE INTO transaction_history_hides (
    user_id,
    transaction_id,
    created_at,
    updated_at
) VALUES (
    :user_id,
    :transaction_id,
    :created_at,
    :updated_at
);
