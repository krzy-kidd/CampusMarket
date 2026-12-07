DELETE FROM notifications
WHERE user_id = :user_id AND id = :notification_id;
