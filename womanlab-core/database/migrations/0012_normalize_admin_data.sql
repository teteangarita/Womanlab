-- Remediación idempotente para copias de producción.
-- Respaldar la base antes de ejecutar.

SET @column_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'site_content' AND COLUMN_NAME = 'es_promocion'
);
SET @sql = IF(@column_exists = 0,
  'ALTER TABLE site_content ADD COLUMN es_promocion TINYINT(1) NOT NULL DEFAULT 0 AFTER description',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @index_exists = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'site_content' AND INDEX_NAME = 'ix_site_content_section_promo_active'
);
SET @sql = IF(@index_exists = 0,
  'ALTER TABLE site_content ADD INDEX ix_site_content_section_promo_active (section, es_promocion, activo)',
  'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Normalizar campos vacíos y textos accidentales.
UPDATE productos
SET sku = TRIM(sku),
    nombre = TRIM(nombre),
    descripcion = TRIM(descripcion),
    precio = GREATEST(precio, 0),
    stock = GREATEST(stock, 0);

UPDATE productos SET descripcion = 'Sin descripción registrada.' WHERE descripcion IS NULL OR TRIM(descripcion) = '';

UPDATE site_content
SET slug = LOWER(TRIM(slug)),
    title = TRIM(title),
    description = TRIM(description);

UPDATE site_content SET description = 'Consulta los detalles de este plan.' WHERE description IS NULL OR description = '';

-- Orphan references must not break public/admin rendering.
UPDATE site_content c
LEFT JOIN productos p ON p.sku = c.product_sku
SET c.product_sku = NULL
WHERE c.product_sku IS NOT NULL AND p.id IS NULL;

-- Membership cycles are regular plans, never promotions.
UPDATE site_content
SET es_promocion = 0
WHERE section = 'membership'
  AND (product_sku IS NOT NULL
       OR slug IN ('monthly', 'quarterly', 'semiannual', 'annual'));

-- Known special offers are promotions.
UPDATE site_content
SET es_promocion = 1
WHERE section = 'membership'
  AND slug IN (
    'active-50', 'amigas', 'personalizados-2x1', 'promocion-diciembre',
    'mama-hija-diciembre', 'inauguracion-salon-elite',
    'personal-2x', 'personal-3x', 'personal-4x'
  );

-- Remove promotion state outside memberships.
UPDATE site_content SET es_promocion = 0 WHERE section <> 'membership';

-- Keep details JSON valid and usable.
UPDATE site_content
SET details_json = '{}'
WHERE details_json IS NULL OR NOT JSON_VALID(details_json);

-- Normalize enabled links only when they use supported protocols.
UPDATE site_content
SET link_url = NULL
WHERE link_url IS NOT NULL
  AND (TRIM(link_url) = '' OR link_url NOT REGEXP '^https?://');

-- Recalculate a linked product from CMS title/description/price consistently.
UPDATE productos p
JOIN site_content c ON c.product_sku = p.sku
SET p.nombre = c.title,
    p.descripcion = c.description,
    p.precio = COALESCE(c.price, p.precio),
    p.activo = c.activo;

SELECT 'normalizacion_completada' AS result;
