INSERT INTO saved_searches (
    user_id, name, search_term, category_id, subcategory_id,
    min_price, max_price, condition_rating, sort, created_at, updated_at
)
VALUES (
    :user_id, :name, :search_term, :category_id, :subcategory_id,
    :min_price, :max_price, :condition_rating, :sort, :created_at, :updated_at
);
