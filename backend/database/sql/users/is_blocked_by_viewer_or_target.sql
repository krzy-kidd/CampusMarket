SELECT EXISTS (
    SELECT 1
    FROM user_blocks
    WHERE (blocker_id = :viewer_blocker_id AND blocked_user_id = :target_user_id)
       OR (blocker_id = :target_blocker_id AND blocked_user_id = :viewer_blocked_id)
) AS is_blocked;
