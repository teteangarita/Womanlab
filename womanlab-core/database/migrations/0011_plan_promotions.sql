ALTER TABLE site_content
  ADD COLUMN es_promocion TINYINT(1) NOT NULL DEFAULT 0 AFTER description,
  ADD INDEX ix_site_content_section_promo_active (section, es_promocion, activo);

UPDATE site_content
SET es_promocion = 1
WHERE section = 'membership'
  AND slug IN (
    'active-50', 'amigas', 'personalizados-2x1',
    'mama-hija-diciembre', 'inauguracion-salon-elite',
    'personal-2x', 'personal-3x', 'personal-4x'
  );
