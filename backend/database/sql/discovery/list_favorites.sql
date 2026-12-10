SELECT listing.id, listing.title, listing.price, listing.listing_status,
       listing.quantity_available, listing.condition_rating,
       category.category_name,
       seller.id AS seller_id, seller.first_name AS seller_first_name, seller.last_name AS seller_last_name,
       (SELECT image.image_url
        FROM listing_images AS image
        WHERE image.listing_id = listing.id
        ORDER BY image.position
        LIMIT 1) AS image_url,
       favorite.created_at AS favorited_at
FROM listing_favorites AS favorite
INNER JOIN listings AS listing ON listing.id = favorite.listing_id
INNER JOIN categories AS category ON category.id = listing.category_id
INNER JOIN users AS seller ON seller.id = listing.seller_id
WHERE favorite.user_id = :user_id
  AND listing.listing_status = 'available'
  AND seller.account_status = 'active'
  AND seller.email_verified_at IS NOT NULL
  AND EXISTS (
      SELECT 1
      FROM academic_years AS academic_year
      INNER JOIN verifications AS verification
          ON verification.academic_year_id = academic_year.id
      WHERE academic_year.is_current = 1
        AND verification.user_id = seller.id
        AND verification.submission_status = 'approved'
  )
  AND NOT EXISTS (
      SELECT 1
      FROM user_blocks AS user_block
      WHERE (user_block.blocker_id = :viewer_blocker_id
             AND user_block.blocked_user_id = seller.id)
         OR (user_block.blocker_id = seller.id
             AND user_block.blocked_user_id = :seller_blocker_id)
  )
ORDER BY favorite.created_at DESC, favorite.listing_id DESC
LIMIT 500;
