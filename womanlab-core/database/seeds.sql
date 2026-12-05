INSERT INTO productos (sku, nombre, descripcion, precio, stock, imagen_url, activo) VALUES
('plan-membership-monthly', 'Membresía Woman Lab (Mensual)', 'Acceso mensual al gimnasio.', 40000, 999999, 'assets/images/hero_gym.png', 1),
('plan-membership-quarterly', 'Membresía Woman Lab (Trimestral)', 'Acceso trimestral al gimnasio.', 105000, 999999, 'assets/images/hero_gym.png', 1),
('plan-membership-semiannual', 'Membresía Woman Lab (Semestral)', 'Acceso semestral al gimnasio.', 192000, 999999, 'assets/images/hero_gym.png', 1),
('plan-membership-annual', 'Membresía Woman Lab (Anual)', 'Acceso anual al gimnasio.', 336000, 999999, 'assets/images/hero_gym.png', 1),
('serv-nutricion', 'Asesoría Nutricionista Deportivo', 'Sesión de asesoría nutricional deportiva.', 30000, 999999, 'assets/images/nutrition.png', 1),
('serv-kinesiologia', 'Sesión Kinesiología & Fisioterapia', 'Sesión de kinesiología y fisioterapia.', 38000, 999999, 'assets/images/kinesiology.png', 1),
('product-water-sparkling', 'Agua Cachantun gasificada', 'Agua gasificada.', 1500, 100, 'assets/images/hero_gym.png', 1),
('product-gatorade', 'Gatorade', 'Bebida isotónica.', 2500, 100, 'assets/images/hero_gym.png', 1),
('product-gatorade-zero', 'Gatorade Zero', 'Bebida isotónica sin azúcar.', 3000, 100, 'assets/images/hero_gym.png', 1),
('product-gatorlit-recover', 'Gatorlit Recover', 'Bebida isotónica.', 3000, 100, 'assets/images/hero_gym.png', 1),
('product-redbull-250ml', 'Redbull 250 ml', 'Lata de 250 ml.', 2500, 100, 'assets/images/hero_gym.png', 1),
('product-botella-teal-1500', 'Botella Deportiva Teal 1.5 L', 'Botella con bombilla, asa y bola mezcladora. Marcas de hidratación por hora.', 6000, 100, 'assets/images/products/botella-teal-2.png', 1),
('product-botella-gris-proud', 'Botella Deportiva Gris "Proud"', 'Botella de gran capacidad con asa de transporte, bombilla y medidor en ml.', 6000, 100, 'assets/images/products/botella-gris-2.png', 1)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), descripcion = VALUES(descripcion), precio = VALUES(precio);

-- Cuenta exclusivamente local/de prueba: admin@example.test / AuditOnly-2026-Test!
-- Reemplazar por un hash nuevo antes de desplegar y borrar esta cuenta de prueba.
INSERT INTO usuarios (nombre, email, password_hash, rol, email_verificado_en) VALUES
('Admin de pruebas', 'admin@example.test', '$2y$12$.lDn1j7FHeW7DH2ith2E6eYqK/p4tPwaVRdLcrYmSXhC1pYqEYhea', 'admin', CURRENT_TIMESTAMP)
ON DUPLICATE KEY UPDATE
	nombre = VALUES(nombre),
	password_hash = VALUES(password_hash),
	rol = VALUES(rol),
	email_verificado_en = COALESCE(email_verificado_en, VALUES(email_verificado_en));

INSERT IGNORE INTO site_content
	(section, slug, title, description, price, product_sku, image_url, link_url, details_json, sort_order, activo)
VALUES
('membership', 'monthly', 'Membresía Woman Lab (Mensual)', 'Acceso a la zona de musculación y cardio, app de rutinas, lockers y duchas.', 40000, 'plan-membership-monthly', NULL, NULL, '{"cycle":"monthly","term":"mes","display_title":"Membresía Única","features":["Pase libre zona musculación & cardio","App de seguimiento de rutinas"],"note":"Nutrición y kinesiología se reservan por separado."}', 10, 1),
('membership', 'quarterly', 'Membresía Woman Lab (Trimestral)', 'Acceso trimestral al gimnasio.', 105000, 'plan-membership-quarterly', NULL, NULL, '{"cycle":"quarterly","term":"trimestre"}', 20, 1),
('membership', 'semiannual', 'Membresía Woman Lab (Semestral)', 'Acceso semestral al gimnasio.', 192000, 'plan-membership-semiannual', NULL, NULL, '{"cycle":"semiannual","term":"semestre"}', 30, 1),
('membership', 'annual', 'Membresía Woman Lab (Anual)', 'Acceso anual al gimnasio.', 336000, 'plan-membership-annual', NULL, NULL, '{"cycle":"annual","term":"año"}', 40, 1),
('membership', 'active-50', 'Mujer Activa 50+', 'Una mensualidad especial para mujeres desde los 50 años.', 25000, NULL, NULL, 'https://wa.me/message/ETH2YQ3YBNFMC1', '{"term":"mes","button_text":"Consultar este plan","features":["Lunes a viernes: 12:30 a 15:30","Sábados: 09:00 a 15:00"]}', 50, 1),
('membership', 'amigas', 'Plan Amigas', 'Entrena junto a tu amiga y obtengan un precio especial.', 30000, NULL, NULL, 'https://wa.me/message/ETH2YQ3YBNFMC1', '{"term":"persona al mes","button_text":"Consultar plan para dos","features":["Lunes a viernes: 07:00 a 22:00","Sábados: 09:00 a 15:00"]}', 60, 1),
('membership', 'mama-hija-diciembre', '¡MAMÁ E HIJA, ENTRENEN JUNTAS!', 'En Woman Lab creemos que nunca es tarde para comenzar a cuidarse. Durante diciembre tienes una promoción especial para compartir tiempo de calidad y construir hábitos saludables.', 59990, NULL, NULL, 'https://wa.me/56973030060?text=Hola%20Woman%20Lab%2C%20quiero%20consultar%20por%20la%20promoci%C3%B3n%20MAM%C3%81%20E%20HIJA%20de%202%20membres%C3%ADas%20por%20%2459.990.%20Necesito%20consultar%20la%20disponibilidad.', '{"term":"2 membresías · diciembre","button_text":"Consultar disponibilidad por WhatsApp","features":["Entrenen juntas","Motívense mutuamente","Compartan tiempo de calidad","Construyan hábitos saludables","Promoción válida durante diciembre"]}', 65, 1),
('membership', 'inauguracion-salon-elite', '¡INAUGURAMOS Y TENEMOS UN REGALO PARA TI!', 'Al contratar tu membresía mensual de $40.000 durante el día de inauguración, recibe un regalo especial de Salón Elite: permanente de manos o pies, o lavado + brushing.', 40000, NULL, NULL, 'https://wa.me/56973030060?text=Hola%20Woman%20Lab%2C%20quiero%20consultar%20por%20la%20promoci%C3%B3n%20de%20inauguraci%C3%B3n%20con%20Sal%C3%B3n%20Elite.%20Necesito%20confirmar%20la%20disponibilidad%20para%20el%2010%20de%20diciembre.', '{"term":"día de inauguración · 10 de diciembre","button_text":"Consultar disponibilidad por WhatsApp","features":["Membresía mensual de $40.000","Permanente de manos o pies","Lavado + brushing","Promoción exclusiva y válida solo físicamente el 10 de diciembre"]}', 70, 1),
('contact', 'address', 'Dirección', 'Av. Michimalonco 1231, San Pedro de la Paz', NULL, NULL, NULL, 'https://www.google.com/maps/search/?api=1&query=Av.+Michimalonco+1231,+San+Pedro+de+la+Paz', '{}', 10, 1),
('contact', 'whatsapp', 'WhatsApp', 'WhatsApp Directo', NULL, NULL, NULL, 'https://wa.me/message/ETH2YQ3YBNFMC1', '{}', 20, 1),
('contact', 'instagram', 'Instagram', '@womanlab.cl', NULL, NULL, NULL, 'https://www.instagram.com/womanlab.cl/', '{}', 30, 1)