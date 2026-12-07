UPDATE transactions
SET meetup_date = :meetup_date,
    updated_at = CURRENT_TIMESTAMP,
    meetup_time = :meetup_time,
    meetup_location = :meetup_location,
    meetup_location_id = :meetup_location_id,
    buyer_meetup_confirmed_at = :buyer_meetup_confirmed_at,
    seller_meetup_confirmed_at = :seller_meetup_confirmed_at,
    meetup_reminder_24h_sent_at = CASE
        WHEN :reset_reminder_24h = 1 THEN NULL
        ELSE meetup_reminder_24h_sent_at
    END,
    meetup_reminder_2h_sent_at = CASE
        WHEN :reset_reminder_2h = 1 THEN NULL
        ELSE meetup_reminder_2h_sent_at
    END,
    transaction_status = :transaction_status
WHERE id = :transaction_id
  AND transaction_status IN ('pending_agreement', 'meetup_arranged');
