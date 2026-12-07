SELECT
    (SELECT COUNT(*)
     FROM transactions
     WHERE seller_id = :sales_user_id AND transaction_status = 'completed') AS completed_sales_count,
    (SELECT COUNT(*)
     FROM transactions
     WHERE buyer_id = :purchases_user_id AND transaction_status = 'completed') AS completed_purchases_count,
    (SELECT COUNT(*)
     FROM transactions
     WHERE (buyer_id = :cancelled_buyer_user_id OR seller_id = :cancelled_seller_user_id)
       AND transaction_status = 'cancelled') AS cancelled_transactions_count;
