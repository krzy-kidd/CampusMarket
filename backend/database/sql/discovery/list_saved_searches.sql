SELECT id, name, search_term, category_id, subcategory_id,
       min_price, max_price, condition_rating, sort, created_at
FROM saved_searches
WHERE user_id = :user_id
ORDER BY created_at DESC, id DESC
LIMIT 100;
