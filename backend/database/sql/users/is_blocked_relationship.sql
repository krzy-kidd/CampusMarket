SELECT EXISTS (
    SELECT 1
    FROM user_blocks
    WHERE (blocker_id = :first_blocker_id AND blocked_user_id = :first_blocked_id)
       OR (blocker_id = :second_blocker_id AND blocked_user_id = :second_blocked_id)
) AS is_blocked;
