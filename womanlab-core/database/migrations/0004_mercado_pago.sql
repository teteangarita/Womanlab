ALTER TABLE ordenes
  ADD COLUMN mp_idempotency_key CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
  ADD COLUMN mp_preference_id VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL,
  ADD COLUMN mp_payment_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
  ADD UNIQUE KEY uq_ordenes_mp_idempotency (mp_idempotency_key),
  ADD UNIQUE KEY uq_ordenes_mp_payment (mp_payment_id);

CREATE TABLE mp_webhook_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  request_id VARCHAR(200) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  payment_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  raw_payload JSON NOT NULL,
  attempts INT UNSIGNED NOT NULL DEFAULT 0,
  available_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  locked_until DATETIME NULL,
  lock_token CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
  processed_at DATETIME NULL,
  last_error VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_mp_event_request (request_id),
  KEY ix_mp_events_pending (processed_at, available_at, locked_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payment_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_id BIGINT UNSIGNED NOT NULL,
  orden_id BIGINT UNSIGNED NULL,
  mp_payment_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  status VARCHAR(64) NOT NULL,
  status_detail VARCHAR(255) NOT NULL,
  raw_payload JSON NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_payment_logs_event (event_id),
  KEY ix_payment_logs_payment (mp_payment_id),
  CONSTRAINT fk_payment_logs_event FOREIGN KEY (event_id) REFERENCES mp_webhook_events (id),
  CONSTRAINT fk_payment_logs_orden FOREIGN KEY (orden_id) REFERENCES ordenes (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;