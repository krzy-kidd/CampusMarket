SELECT COUNT(*) AS favorite_count
FROM listing_favorites
WHERE user_id = :user_id;
