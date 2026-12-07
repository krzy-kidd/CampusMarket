SELECT listing.id, listing.title, listing.price, listing.quantity_available,
       listing.condition_rating, category.id AS category_id,
       category.category_name,
       seller.id AS seller_id, seller.first_name AS seller_first_name,
       seller.last_name AS seller_last_name,
       (SELECT image.image_url
        FROM listing_images AS image
        WHERE image.listing_id = listing.id
        ORDER BY image.position
        LIMIT 1) AS image_url,
       CASE
           WHEN EXISTS (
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
           ) THEN 'Matches a saved search'
           WHEN EXISTS (
               SELECT 1
               FROM listing_favorites AS favorite
               INNER JOIN listings AS favorited_listing ON favorited_listing.id = favorite.listing_id
               WHERE favorite.user_id = :favorite_reason_user_id
                 AND favorited_listing.category_id = listing.category_id
           ) THEN 'Similar to an item you saved'
           WHEN seller.college = :reason_college AND seller.course = :reason_course
               THEN 'From students in your selected program'
           ELSE 'Popular on campus'
       END AS recommendation_reason,
       (SELECT COUNT(*)
        FROM listings AS category_listing
        WHERE category_listing.category_id = listing.category_id
          AND category_listing.listing_status = 'available') AS category_listing_count
FROM listings AS listing
INNER JOIN users AS seller ON seller.id = listing.seller_id
INNER JOIN categories AS category ON category.id = listing.category_id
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
ORDER BY
    (
        (seller.college = :score_college AND seller.course = :score_course) * 1
        + EXISTS (
            SELECT 1
            FROM listing_favorites AS favorite
            INNER JOIN listings AS favorited_listing ON favorited_listing.id = favorite.listing_id
            WHERE favorite.user_id = :favorite_score_user_id
              AND favorited_listing.category_id = listing.category_id
        ) * 3
        + EXISTS (
            SELECT 1
            FROM saved_searches AS saved_search
            WHERE saved_search.user_id = :saved_search_score_user_id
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
        ) * 4
    ) DESC,
    category_listing_count DESC,
    listing.created_at DESC,
    listing.id DESC
LIMIT 6;
