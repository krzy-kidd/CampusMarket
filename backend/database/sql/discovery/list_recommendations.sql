SELECT top_picks.id,
       top_picks.title,
       top_picks.price,
       top_picks.quantity_available,
       top_picks.condition_rating,
       top_picks.category_id,
       top_picks.category_name,
       top_picks.seller_id,
       top_picks.seller_first_name,
       top_picks.seller_last_name,
       (SELECT image.image_url
        FROM listing_images AS image
        WHERE image.listing_id = top_picks.id
        ORDER BY image.position
        LIMIT 1) AS image_url,
       CASE
           WHEN top_picks.matches_saved_search = 1 THEN 'Matches a saved search'
           WHEN top_picks.matches_favorite_category = 1 THEN 'Similar to an item you saved'
           WHEN top_picks.matches_program = 1 THEN 'From students in your selected program'
           ELSE 'Popular on campus'
       END AS recommendation_reason,
       top_picks.category_listing_count
FROM (
    SELECT ranked.id,
           ranked.title,
           ranked.price,
           ranked.quantity_available,
           ranked.condition_rating,
           ranked.created_at,
           ranked.category_id,
           ranked.category_name,
           ranked.seller_id,
           ranked.seller_first_name,
           ranked.seller_last_name,
           ranked.category_listing_count,
           ranked.matches_program,
           ranked.matches_favorite_category,
           ranked.matches_saved_search,
           (ranked.matches_program * 1
            + ranked.matches_favorite_category * 3
            + ranked.matches_saved_search * 4) AS match_score
    FROM (
        SELECT listing.id,
               listing.title,
               listing.price,
               listing.quantity_available,
               listing.condition_rating,
               listing.created_at,
               category.id AS category_id,
               category.category_name,
               seller.id AS seller_id,
               seller.first_name AS seller_first_name,
               seller.last_name AS seller_last_name,
               COALESCE(cat_counts.listing_count, 0) AS category_listing_count,
               (seller.college = :reason_college AND seller.course = :reason_course) AS matches_program,
               (fav_cats.category_id IS NOT NULL) AS matches_favorite_category,
               EXISTS (
                   SELECT 1
                   FROM saved_searches AS saved_search
                   WHERE saved_search.user_id = :saved_search_reason_user_id
                     AND (saved_search.search_term IS NOT NULL
                          OR saved_search.category_id IS NOT NULL
                          OR saved_search.min_price IS NOT NULL
                          OR saved_search.max_price IS NOT NULL
                          OR saved_search.condition_rating IS NOT NULL)
                     AND (saved_search.search_term IS NULL
                          OR listing.title LIKE CONCAT('%', saved_search.search_term, '%')
                          OR listing.description LIKE CONCAT('%', saved_search.search_term, '%'))
                     AND (saved_search.category_id IS NULL OR saved_search.category_id = listing.category_id)
                     AND (saved_search.subcategory_id IS NULL OR saved_search.subcategory_id = listing.subcategory_id)
                     AND (saved_search.min_price IS NULL OR listing.price >= saved_search.min_price)
                     AND (saved_search.max_price IS NULL OR listing.price <= saved_search.max_price)
                     AND (saved_search.condition_rating IS NULL OR listing.condition_rating = saved_search.condition_rating)
               ) AS matches_saved_search
        FROM listings AS listing
        INNER JOIN users AS seller ON seller.id = listing.seller_id
        INNER JOIN categories AS category ON category.id = listing.category_id
        LEFT JOIN (
            SELECT category_id, COUNT(*) AS listing_count
            FROM listings
            WHERE listing_status = 'available'
            GROUP BY category_id
        ) AS cat_counts ON cat_counts.category_id = listing.category_id
        LEFT JOIN (
            SELECT DISTINCT favorited_listing.category_id
            FROM listing_favorites AS favorite
            INNER JOIN listings AS favorited_listing ON favorited_listing.id = favorite.listing_id
            WHERE favorite.user_id = :favorite_reason_user_id
        ) AS fav_cats ON fav_cats.category_id = listing.category_id
        WHERE listing.listing_status = 'available'
          AND seller.account_status = 'active'
          AND seller.email_verified_at IS NOT NULL
          AND seller.id <> :exclude_user_id
          AND NOT EXISTS (
              SELECT 1
              FROM listing_favorites AS own_favorite
              WHERE own_favorite.user_id = :exclude_favorite_user_id
                AND own_favorite.listing_id = listing.id
          )
          AND NOT EXISTS (
              SELECT 1
              FROM user_blocks AS user_block
              WHERE (user_block.blocker_id = :viewer_blocker_id
                     AND user_block.blocked_user_id = seller.id)
                 OR (user_block.blocker_id = seller.id
                     AND user_block.blocked_user_id = :seller_blocker_id)
          )
          AND EXISTS (
              SELECT 1
              FROM academic_years AS academic_year
              INNER JOIN verifications AS verification
                  ON verification.academic_year_id = academic_year.id
              WHERE academic_year.is_current = 1
                AND verification.user_id = seller.id
                AND verification.submission_status = 'approved'
          )
    ) AS ranked
    ORDER BY
        match_score DESC,
        ranked.category_listing_count DESC,
        ranked.created_at DESC,
        ranked.id DESC
    LIMIT 6
) AS top_picks
ORDER BY
    top_picks.match_score DESC,
    top_picks.category_listing_count DESC,
    top_picks.created_at DESC,
    top_picks.id DESC;
