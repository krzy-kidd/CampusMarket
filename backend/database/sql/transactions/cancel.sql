UPDATE transactions
SET transaction_status = 'cancelled',
    active_listing_id = NULL,
    updated_at = CURRENT_TIMESTAMP,
    cancelled_at = :cancelled_at,
    cancellation_reason = :cancellation_reason,
    cancellation_requested_by = NULL,
    cancellation_requested_at = CASE
        WHEN :preserve_cancellation_requested_at = 1 THEN cancellation_requested_at
        ELSE NULL
    END,
    cancellation_request_reason = NULL,
    seller_unlock_requested_at = NULL,
    buyer_unlock_response_deadline = NULL,
    meetup_reminder_24h_sent_at = NULL,
    meetup_reminder_2h_sent_at = NULL
WHERE id = :transaction_id
  AND transaction_status IN ('pending_agreement', 'meetup_arranged', 'disputed');
