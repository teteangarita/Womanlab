-- Repair the four canonical membership records and restore the seeded monthly price.
-- Run once on existing MariaDB installations after taking a database backup.
START TRANSACTION;

UPDATE productos
SET precio = 40000
WHERE sku = 'plan-membership-monthly';

UPDATE site_content c
JOIN productos p ON p.sku = CASE c.slug
  WHEN 'monthly' THEN 'plan-membership-monthly'
  WHEN 'quarterly' THEN 'plan-membership-quarterly'
  WHEN 'semiannual' THEN 'plan-membership-semiannual'
  WHEN 'annual' THEN 'plan-membership-annual'
END
SET c.product_sku = p.sku,
    c.price = p.precio,
    c.details_json = JSON_SET(
      c.details_json,
      '$.cycle', CASE c.slug
        WHEN 'monthly' THEN 'monthly'
        WHEN 'quarterly' THEN 'quarterly'
        WHEN 'semiannual' THEN 'semiannual'
        WHEN 'annual' THEN 'annual'
      END,
      '$.term', CASE c.slug
        WHEN 'monthly' THEN 'mes'
        WHEN 'quarterly' THEN 'trimestre'
        WHEN 'semiannual' THEN 'semestre'
        WHEN 'annual' THEN 'año'
      END
    )
WHERE c.section = 'membership'
  AND c.es_promocion = 0
  AND c.slug IN ('monthly', 'quarterly', 'semiannual', 'annual');

COMMIT;
