SELECT category.id, category.category_name, COUNT(listing.id) AS listing_count
FROM categories AS category
INNER JOIN listings AS listing
    ON listing.category_id = category.id
   AND listing.listing_status = 'available'
INNER JOIN users AS seller
    ON seller.id = listing.seller_id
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
GROUP BY category.id, category.category_name
HAVING COUNT(listing.id) > 0
ORDER BY listing_count DESC, category.category_name
LIMIT 6;
