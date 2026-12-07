UPDATE transactions
SET buyer_completion_confirmed_at = CASE
        WHEN :buyer_is_actor = 1 THEN :buyer_confirmed_at
        ELSE buyer_completion_confirmed_at
    END,
    seller_completion_confirmed_at = CASE
        WHEN :seller_is_actor = 1 THEN :seller_confirmed_at
        ELSE seller_completion_confirmed_at
    END,
    transaction_status = CASE
        WHEN :complete_transaction = 1 THEN 'completed'
        ELSE transaction_status
    END,
    active_listing_id = CASE
        WHEN :release_listing_claim = 1 THEN NULL
        ELSE active_listing_id
    END,
    completed_at = CASE
        WHEN :set_completed_at = 1 THEN :completed_at
        ELSE completed_at
    END,
    updated_at = CURRENT_TIMESTAMP
WHERE id = :transaction_id
  AND transaction_status = 'meetup_arranged';
