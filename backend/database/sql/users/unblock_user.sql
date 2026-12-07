DELETE FROM user_blocks
WHERE blocker_id = :blocker_id
  AND blocked_user_id = :blocked_user_id;
