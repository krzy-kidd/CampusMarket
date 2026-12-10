SELECT COUNT(*) AS saved_search_count
FROM saved_searches
WHERE user_id = :user_id;
