SELECT id, buyer_id, seller_id, meetup_date, meetup_time, meetup_location
FROM transactions
WHERE transaction_status = 'meetup_arranged'
  AND buyer_completion_confirmed_at IS NULL
  AND seller_completion_confirmed_at IS NULL
  AND meetup_reminder_2h_sent_at IS NULL
  AND TIMESTAMP(meetup_date, meetup_time) > :current_time
  AND TIMESTAMP(meetup_date, meetup_time) <= :two_hour_cutoff
ORDER BY meetup_date, meetup_time, id
