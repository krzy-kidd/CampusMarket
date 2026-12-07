INSERT IGNORE INTO message_reminder_sends (user_id, conversation_id, message_id, sent_at)
SELECT :user_id, :conversation_id, :message_id, :sent_at
FROM messages AS message
WHERE message.id = :checked_message_id
  AND message.conversation_id = :checked_conversation_id
  AND message.sender_id <> :checked_user_id
  AND message.read_at IS NULL
  AND message.sent_at <= :unread_cutoff
  AND NOT EXISTS (
      SELECT 1 FROM messages AS newer_message
      WHERE newer_message.conversation_id = message.conversation_id
        AND newer_message.sender_id = message.sender_id
        AND newer_message.read_at IS NULL
        AND newer_message.id > message.id
  )
  AND NOT EXISTS (
      SELECT 1 FROM message_reminder_sends AS reminder
      WHERE reminder.user_id = :cooldown_user_id
        AND reminder.conversation_id = :cooldown_conversation_id
        AND reminder.sent_at >= :cooldown_cutoff
  )
  AND NOT EXISTS (
      SELECT 1
      FROM conversations AS conversation
      INNER JOIN user_blocks AS block
          ON (block.blocker_id = conversation.buyer_id AND block.blocked_user_id = conversation.seller_id)
          OR (block.blocker_id = conversation.seller_id AND block.blocked_user_id = conversation.buyer_id)
      WHERE conversation.id = :blocked_conversation_id
  );
