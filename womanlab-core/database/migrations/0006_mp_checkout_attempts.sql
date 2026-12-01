CREATE TABLE mp_checkout_attempts (
  request_key CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  payload_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  orden_id BIGINT UNSIGNED NULL,
  payment_url VARCHAR(2048) NULL,
  state ENUM('processing', 'ready', 'failed') NOT NULL DEFAULT 'processing',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (request_key),
  UNIQUE KEY uq_checkout_attempt_order (orden_id),
  CONSTRAINT fk_mp_checkout_order FOREIGN KEY (orden_id) REFERENCES ordenes (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;