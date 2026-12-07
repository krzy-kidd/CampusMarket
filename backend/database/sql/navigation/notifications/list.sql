SELECT id, user_id, notification_type, message, action_url, is_read, read_at, created_at
FROM notifications
WHERE user_id = :user_id
  AND (:has_cursor = 0 OR created_at < :cursor_created_at
       OR (created_at = :cursor_created_at_tie AND id < :cursor_id))
ORDER BY created_at DESC, id DESC
LIMIT :limit;
