SELECT id, user_id, notification_type, message, action_url, is_read, read_at, created_at
FROM notifications
WHERE user_id = :user_id AND id = :notification_id
LIMIT 1;
