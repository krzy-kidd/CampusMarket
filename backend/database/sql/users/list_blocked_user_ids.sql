SELECT DISTINCT CASE
    WHEN blocker_id = :viewer_id THEN blocked_user_id
    ELSE blocker_id
END AS user_id
FROM user_blocks
WHERE blocker_id = :viewer_id_for_blocker
   OR blocked_user_id = :viewer_id_for_blocked;
