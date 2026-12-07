UPDATE transactions
SET updated_at = CURRENT_TIMESTAMP,
    seller_unlock_requested_at = NULL,
    buyer_unlock_response_deadline = NULL
WHERE id = :transaction_id;
