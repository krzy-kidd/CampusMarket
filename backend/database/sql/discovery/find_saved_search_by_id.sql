SELECT id, name, search_term, category_id, subcategory_id,
       min_price, max_price, condition_rating, sort, created_at
FROM saved_searches
WHERE user_id = :user_id AND id = :saved_search_id
LIMIT 1;
