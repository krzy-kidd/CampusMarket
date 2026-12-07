-- Add payment-method agreement and two-party payment confirmation fields.
-- Select the intended database before running this file. Do not use mysql_schema.sql on an existing database.

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'transactions' AND column_name = 'payment_method'
    ),
    'SELECT 1',
    'ALTER TABLE transactions ADD COLUMN payment_method ENUM(''cash'', ''bank_transfer'', ''e_wallet'') NULL AFTER seller_completion_confirmed_at'
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'transactions' AND column_name = 'buyer_payment_method_confirmed_at'
    ),
    'SELECT 1',
    'ALTER TABLE transactions ADD COLUMN buyer_payment_method_confirmed_at TIMESTAMP NULL AFTER payment_method'
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'transactions' AND column_name = 'seller_payment_method_confirmed_at'
    ),
    'SELECT 1',
    'ALTER TABLE transactions ADD COLUMN seller_payment_method_confirmed_at TIMESTAMP NULL AFTER buyer_payment_method_confirmed_at'
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'transactions' AND column_name = 'buyer_payment_confirmed_at'
    ),
    'SELECT 1',
    'ALTER TABLE transactions ADD COLUMN buyer_payment_confirmed_at TIMESTAMP NULL AFTER seller_payment_method_confirmed_at'
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

SET @upgrade_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'transactions' AND column_name = 'seller_payment_confirmed_at'
    ),
    'SELECT 1',
    'ALTER TABLE transactions ADD COLUMN seller_payment_confirmed_at TIMESTAMP NULL AFTER buyer_payment_confirmed_at'
);
PREPARE upgrade_statement FROM @upgrade_sql;
EXECUTE upgrade_statement;
DEALLOCATE PREPARE upgrade_statement;

DROP TRIGGER IF EXISTS transactions_validate_claim_insert;
DROP TRIGGER IF EXISTS transactions_validate_claim_update;

DELIMITER $$

CREATE TRIGGER transactions_validate_claim_insert
BEFORE INSERT ON transactions
FOR EACH ROW
BEGIN
    IF NEW.buyer_id = NEW.seller_id
        OR NOT EXISTS (SELECT 1 FROM listings WHERE id = NEW.listing_id AND seller_id = NEW.seller_id)
        OR NEW.agreed_price <> (SELECT price FROM listings WHERE id = NEW.listing_id)
        OR NEW.transaction_status <> 'pending_agreement'
        OR (NEW.transaction_status IN ('pending_agreement', 'meetup_arranged', 'disputed')
            AND (NEW.active_listing_id IS NULL OR NEW.active_listing_id <> NEW.listing_id))
        OR (NEW.transaction_status IN ('completed', 'cancelled') AND NEW.active_listing_id IS NOT NULL)
        OR (NEW.transaction_status IN ('meetup_arranged', 'completed') AND
            (NEW.meetup_date IS NULL OR NEW.meetup_time IS NULL OR NEW.meetup_location IS NULL
             OR NEW.buyer_meetup_confirmed_at IS NULL OR NEW.seller_meetup_confirmed_at IS NULL))
        OR (NEW.transaction_status = 'completed' AND
            (NEW.buyer_completion_confirmed_at IS NULL OR NEW.seller_completion_confirmed_at IS NULL
             OR NEW.completed_at IS NULL OR NEW.payment_method IS NULL
             OR NEW.buyer_payment_method_confirmed_at IS NULL OR NEW.seller_payment_method_confirmed_at IS NULL
             OR NEW.buyer_payment_confirmed_at IS NULL OR NEW.seller_payment_confirmed_at IS NULL))
        OR (NEW.transaction_status = 'cancelled' AND
            (NEW.cancellation_reason IS NULL OR TRIM(NEW.cancellation_reason) = ''))
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Transaction state, confirmations, participants, or listing claim are invalid';
    END IF;
END$$

CREATE TRIGGER transactions_validate_claim_update
BEFORE UPDATE ON transactions
FOR EACH ROW
BEGIN
    IF NEW.buyer_id = NEW.seller_id
        OR NOT EXISTS (SELECT 1 FROM listings WHERE id = NEW.listing_id AND seller_id = NEW.seller_id)
        OR (OLD.transaction_status <> NEW.transaction_status AND NOT (
            (OLD.transaction_status = 'pending_agreement' AND NEW.transaction_status IN ('meetup_arranged', 'cancelled'))
            OR (OLD.transaction_status = 'meetup_arranged' AND NEW.transaction_status IN ('pending_agreement', 'completed', 'cancelled', 'disputed'))
            OR (OLD.transaction_status = 'disputed' AND NEW.transaction_status IN ('meetup_arranged', 'cancelled'))
        ))
        OR (NEW.transaction_status IN ('pending_agreement', 'meetup_arranged', 'disputed')
            AND (NEW.active_listing_id IS NULL OR NEW.active_listing_id <> NEW.listing_id))
        OR (NEW.transaction_status IN ('completed', 'cancelled') AND NEW.active_listing_id IS NOT NULL)
        OR (NEW.transaction_status IN ('meetup_arranged', 'completed') AND
            (NEW.meetup_date IS NULL OR NEW.meetup_time IS NULL OR NEW.meetup_location IS NULL
             OR NEW.buyer_meetup_confirmed_at IS NULL OR NEW.seller_meetup_confirmed_at IS NULL))
        OR (NEW.transaction_status = 'completed' AND
            (NEW.buyer_completion_confirmed_at IS NULL OR NEW.seller_completion_confirmed_at IS NULL
             OR NEW.completed_at IS NULL))
        OR (OLD.transaction_status <> 'completed' AND NEW.transaction_status = 'completed' AND
            (NEW.payment_method IS NULL OR NEW.buyer_payment_method_confirmed_at IS NULL
             OR NEW.seller_payment_method_confirmed_at IS NULL OR NEW.buyer_payment_confirmed_at IS NULL
             OR NEW.seller_payment_confirmed_at IS NULL))
        OR (NEW.transaction_status = 'cancelled' AND
            (NEW.cancellation_reason IS NULL OR TRIM(NEW.cancellation_reason) = ''))
    THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Transaction state, confirmations, participants, or listing claim are invalid';
    END IF;
END$$

DELIMITER ;
