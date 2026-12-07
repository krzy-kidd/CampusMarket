INSERT IGNORE INTO listing_favorites (user_id, listing_id, created_at)
VALUES (:user_id, :listing_id, :created_at);
