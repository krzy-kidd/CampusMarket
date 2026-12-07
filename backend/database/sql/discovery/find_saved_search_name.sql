SELECT id
FROM saved_searches
WHERE user_id = :user_id AND LOWER(name) = LOWER(:name)
LIMIT 1;
