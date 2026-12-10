SELECT due.user_id, due.conversation_id, due.message_id,
       listing.title AS listing_title,
       sender.first_name AS sender_first_name,
       sender.last_name AS sender_last_name
FROM (
    SELECT conversation.id AS conversation_id, conversation.seller_id AS user_id,
           MAX(message.id) AS message_id, :buyer_unread_cutoff AS unread_cutoff
    FROM conversations AS conversation
    INNER JOIN messages AS message
        ON message.conversation_id = conversation.id
       AND message.sender_id = conversation.buyer_id
       AND message.read_at IS NULL
    WHERE NOT EXISTS (
          SELECT 1 FROM user_blocks AS block
          WHERE (block.blocker_id = conversation.buyer_id AND block.blocked_user_id = conversation.seller_id)
             OR (block.blocker_id = conversation.seller_id AND block.blocked_user_id = conversation.buyer_id)
      )
    GROUP BY conversation.id, conversation.seller_id
    UNION ALL
    SELECT conversation.id AS conversation_id, conversation.buyer_id AS user_id,
           MAX(message.id) AS message_id, :seller_unread_cutoff AS unread_cutoff
    FROM conversations AS conversation
    INNER JOIN messages AS message
        ON message.conversation_id = conversation.id
       AND message.sender_id = conversation.seller_id
       AND message.read_at IS NULL
    WHERE NOT EXISTS (
          SELECT 1 FROM user_blocks AS block
          WHERE (block.blocker_id = conversation.buyer_id AND block.blocked_user_id = conversation.seller_id)
             OR (block.blocker_id = conversation.seller_id AND block.blocked_user_id = conversation.buyer_id)
      )
    GROUP BY conversation.id, conversation.buyer_id
) AS due
INNER JOIN messages AS latest_message ON latest_message.id = due.message_id
INNER JOIN conversations AS conversation ON conversation.id = due.conversation_id
INNER JOIN listings AS listing ON listing.id = conversation.listing_id
INNER JOIN users AS sender ON sender.id = latest_message.sender_id
INNER JOIN users AS recipient ON recipient.id = due.user_id AND recipient.account_status = 'active'
WHERE NOT EXISTS (
    SELECT 1 FROM message_reminder_sends AS reminder
    WHERE reminder.user_id = due.user_id
      AND reminder.conversation_id = due.conversation_id
      AND reminder.message_id = due.message_id
)
  AND NOT EXISTS (
    SELECT 1 FROM message_reminder_sends AS recent_reminder
    WHERE recent_reminder.user_id = due.user_id
      AND recent_reminder.conversation_id = due.conversation_id
      AND recent_reminder.sent_at >= :cooldown_cutoff
  )
  AND latest_message.sent_at <= due.unread_cutoff
ORDER BY latest_message.sent_at, latest_message.id
LIMIT 500;
