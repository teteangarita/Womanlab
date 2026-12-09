CREATE TABLE IF NOT EXISTS usuarios (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  telefono VARCHAR(40) NOT NULL DEFAULT '',
  direccion VARCHAR(255) NOT NULL DEFAULT '',
  password_hash VARCHAR(255) NOT NULL,
  rol ENUM('cliente', 'admin') NOT NULL DEFAULT 'cliente',
  token_verificacion CHAR(64) NULL,
  token_verificacion_expira_en DATETIME NULL,
  email_verificado_en DATETIME NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_usuarios_email (email),
  UNIQUE KEY uq_usuarios_token_verificacion (token_verificacion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS password_resets (
  usuario_id BIGINT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expira_en DATETIME NOT NULL,
  PRIMARY KEY (usuario_id),
  UNIQUE KEY uq_password_resets_token (token_hash),
  CONSTRAINT fk_password_resets_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS auth_rate_limits (
  clave CHAR(64) NOT NULL PRIMARY KEY,
  intentos INT UNSIGNED NOT NULL,
  expira_en DATETIME NOT NULL,
  KEY idx_auth_rate_limits_expira (expira_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS productos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  sku VARCHAR(80) NOT NULL,
  nombre VARCHAR(160) NOT NULL,
  descripcion TEXT NOT NULL,
  precio INT UNSIGNED NOT NULL,
  stock INT UNSIGNED NOT NULL DEFAULT 0,
  imagen_url VARCHAR(500) NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_productos_sku (sku),
  KEY ix_productos_activo (activo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS site_content (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  section ENUM('membership', 'staff', 'service', 'contact') NOT NULL,
  slug VARCHAR(80) NOT NULL,
  title VARCHAR(160) NOT NULL,
  description TEXT NOT NULL,
  es_promocion TINYINT(1) NOT NULL DEFAULT 0,
  price INT UNSIGNED NULL,
  product_sku VARCHAR(80) NULL,
  image_url VARCHAR(500) NULL,
  link_url VARCHAR(500) NULL,
  details_json JSON NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_site_content_section_slug (section, slug),
  KEY ix_site_content_section_active_sort (section, activo, sort_order),
  KEY ix_site_content_section_promo_active (section, es_promocion, activo),
  CONSTRAINT fk_site_content_product_sku FOREIGN KEY (product_sku)
    REFERENCES productos (sku) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ordenes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  codigo_orden CHAR(36) NOT NULL,
  usuario_id BIGINT UNSIGNED NULL,
  cliente_nombre VARCHAR(160) NOT NULL,
  cliente_email VARCHAR(190) NOT NULL,
  cliente_telefono VARCHAR(40) NOT NULL,
  monto_total INT UNSIGNED NOT NULL,
  estado ENUM('PENDIENTE', 'PAGADA', 'RECHAZADA', 'ANULADA') NOT NULL DEFAULT 'PENDIENTE',
  tuu_token VARCHAR(255) NULL,
  tuu_transaction_id VARCHAR(255) NULL,
  tuu_callback_signature CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
  tuu_message VARCHAR(1000) NULL,
  dte_estado ENUM('PENDIENTE', 'EMITIENDO', 'EMITIDO', 'ERROR') NULL,
  dte_referencia VARCHAR(255) NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  expira_en DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ordenes_codigo (codigo_orden),
  UNIQUE KEY uq_ordenes_tuu_transaction (tuu_transaction_id),
  KEY ix_ordenes_estado_expira (estado, expira_en),
  KEY ix_ordenes_email_creado (cliente_email, creado_en),
  CONSTRAINT fk_ordenes_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS orden_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  orden_id BIGINT UNSIGNED NOT NULL,
  producto_id BIGINT UNSIGNED NOT NULL,
  cantidad INT UNSIGNED NOT NULL,
  precio_unitario INT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_orden_items_producto (orden_id, producto_id),
  CONSTRAINT fk_orden_items_orden FOREIGN KEY (orden_id) REFERENCES ordenes (id) ON DELETE CASCADE,
  CONSTRAINT fk_orden_items_producto FOREIGN KEY (producto_id) REFERENCES productos (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payment_receipts (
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

CREATE TABLE IF NOT EXISTS password_resets (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_password_resets_token_hash (token_hash),
  KEY idx_password_resets_user_id (user_id),
  KEY idx_password_resets_expires_at (expires_at),
  CONSTRAINT fk_password_resets_usuario
    FOREIGN KEY (user_id) REFERENCES usuarios(id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;