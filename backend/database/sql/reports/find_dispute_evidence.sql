SELECT evidence_path
FROM reports
WHERE transaction_id = :transaction_id
  AND is_transaction_dispute = TRUE
ORDER BY id DESC
LIMIT 1;
