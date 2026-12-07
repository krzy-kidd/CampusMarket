UPDATE notifications
SET is_read = 1, read_at = :read_at
WHERE user_id = :user_id AND id = :notification_id AND is_read = 0;
