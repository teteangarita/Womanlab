CREATE TABLE payment_receipts (
  order_id BIGINT UNSIGNED NOT NULL,
  status ENUM('pending', 'sending', 'sent') NOT NULL DEFAULT 'pending',
  attempts INT UNSIGNED NOT NULL DEFAULT 0,
  available_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  locked_until DATETIME NULL,
  sent_at DATETIME NULL,
  last_error VARCHAR(255) NULL,
  PRIMARY KEY (order_id),
  KEY ix_payment_receipts_status_available (status, available_at),
  CONSTRAINT fk_payment_receipts_order FOREIGN KEY (order_id) REFERENCES ordenes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
