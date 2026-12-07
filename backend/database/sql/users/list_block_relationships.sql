SELECT
    CASE WHEN blocker_id = :current_user_for_other THEN blocked_user_id ELSE blocker_id END AS other_user_id,
    CASE WHEN blocker_id = :current_user_for_mine THEN 1 ELSE 0 END AS blocked_by_me
FROM user_blocks
WHERE blocker_id = :current_user_as_blocker
   OR blocked_user_id = :current_user_as_blocked;
