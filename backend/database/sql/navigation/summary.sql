SELECT
    (SELECT COUNT(*) FROM notifications
     WHERE user_id = :notification_user_id AND is_read = 0) AS unread_notifications,
    (SELECT COUNT(*) FROM messages
     INNER JOIN conversations ON conversations.id = messages.conversation_id
     WHERE messages.sender_id <> :message_sender_id
       AND messages.read_at IS NULL
       AND (conversations.buyer_id = :message_buyer_id OR conversations.seller_id = :message_seller_id)
    ) AS unread_messages,
    (SELECT COUNT(*) FROM transactions
     WHERE (buyer_id = :transaction_buyer_id OR seller_id = :transaction_seller_id)
       AND transaction_status IN ('pending_agreement', 'meetup_arranged', 'disputed')
    ) AS active_transactions,
    (SELECT COUNT(*) FROM listings
     WHERE seller_id = :listing_seller_id AND listing_status = 'available'
    ) AS available_listings;
