INSERT INTO notifications (user_id, notification_type, message, action_url, is_read, read_at, created_at)
VALUES (:user_id, :notification_type, :message, :action_url, 0, NULL, :created_at);
