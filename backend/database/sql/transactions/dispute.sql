UPDATE transactions
SET transaction_status = 'disputed',
    updated_at = CURRENT_TIMESTAMP,
    disputed_at = :disputed_at,
    seller_unlock_requested_at = NULL,
    buyer_unlock_response_deadline = NULL,
    meetup_reminder_24h_sent_at = NULL,
    meetup_reminder_2h_sent_at = NULL
WHERE id = :transaction_id
  AND transaction_status = 'meetup_arranged';
