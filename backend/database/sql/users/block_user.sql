INSERT IGNORE INTO user_blocks (blocker_id, blocked_user_id, created_at)
VALUES (:blocker_id, :blocked_user_id, :created_at);
