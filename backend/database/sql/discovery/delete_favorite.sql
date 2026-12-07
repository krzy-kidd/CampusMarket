DELETE FROM listing_favorites
WHERE user_id = :user_id AND listing_id = :listing_id;
