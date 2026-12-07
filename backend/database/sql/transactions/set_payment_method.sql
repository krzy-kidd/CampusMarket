UPDATE transactions
SET payment_method = :payment_method,
    buyer_payment_method_confirmed_at = CASE
        WHEN :buyer_is_actor = 1 THEN :buyer_confirmed_at
        WHEN :clear_buyer_confirmation = 1 THEN NULL
        ELSE buyer_payment_method_confirmed_at
    END,
    seller_payment_method_confirmed_at = CASE
        WHEN :seller_is_actor = 1 THEN :seller_confirmed_at
        WHEN :clear_seller_confirmation = 1 THEN NULL
        ELSE seller_payment_method_confirmed_at
    END,
    updated_at = CURRENT_TIMESTAMP
WHERE id = :transaction_id
  AND transaction_status = 'meetup_arranged';
