UPDATE transactions
SET updated_at = CURRENT_TIMESTAMP,
    cancellation_requested_by = NULL,
    cancellation_requested_at = NULL,
    cancellation_request_reason = NULL
WHERE id = :transaction_id;
