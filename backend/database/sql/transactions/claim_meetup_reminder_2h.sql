UPDATE transactions
SET meetup_reminder_2h_sent_at = :sent_at
WHERE id = :transaction_id
  AND transaction_status = 'meetup_arranged'
  AND buyer_completion_confirmed_at IS NULL
  AND seller_completion_confirmed_at IS NULL
  AND meetup_reminder_2h_sent_at IS NULL
  AND TIMESTAMP(meetup_date, meetup_time) > :current_time
  AND TIMESTAMP(meetup_date, meetup_time) <= :two_hour_cutoff;
