UPDATE transactions
SET transaction_status = 'meetup_arranged',
    updated_at = CURRENT_TIMESTAMP,
    meetup_reminder_24h_sent_at = NULL,
    meetup_reminder_2h_sent_at = NULL
WHERE id = :transaction_id
  AND transaction_status = 'disputed';
