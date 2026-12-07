-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Servidor: localhost:3306
-- Tiempo de generación: 06-12-2026 a las 20:24:38
-- Versión del servidor: 10.11.13-MariaDB-cll-lve
-- Versión de PHP: 8.4.28

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de datos: `cwo120169_Womanlab`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `mp_checkout_attempts`
--

CREATE TABLE `mp_checkout_attempts` (
  `request_key` char(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `payload_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `orden_id` bigint(20) UNSIGNED DEFAULT NULL,
  `payment_url` varchar(2048) DEFAULT NULL,
  `state` enum('processing','ready','failed') NOT NULL DEFAULT 'processing',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `mp_webhook_events`
--

CREATE TABLE `mp_webhook_events` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `request_id` varchar(200) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `payment_id` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `raw_payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`raw_payload`)),
  `attempts` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `available_at` datetime NOT NULL DEFAULT current_timestamp(),
  `locked_until` datetime DEFAULT NULL,
  `lock_token` char(32) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `processed_at` datetime DEFAULT NULL,
  `last_error` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `ordenes`
--

CREATE TABLE `ordenes` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `codigo_orden` char(36) NOT NULL,
  `usuario_id` bigint(20) UNSIGNED DEFAULT NULL,
  `cliente_nombre` varchar(160) NOT NULL,
  `cliente_email` varchar(190) NOT NULL,
  `cliente_telefono` varchar(40) NOT NULL,
  `monto_total` int(10) UNSIGNED NOT NULL,
  `estado` enum('PENDIENTE','PAGADA','RECHAZADA','ANULADA','paid_out_of_stock','refunded') NOT NULL DEFAULT 'PENDIENTE',
  `tuu_token` varchar(255) DEFAULT NULL,
  `tuu_transaction_id` varchar(255) DEFAULT NULL,
  `tuu_callback_signature` char(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `tuu_message` varchar(1000) DEFAULT NULL,
  `dte_estado` enum('PENDIENTE','EMITIENDO','EMITIDO','ERROR','pending_retry') DEFAULT NULL,
  `dte_referencia` varchar(255) DEFAULT NULL,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  `actualizado_en` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `expira_en` datetime NOT NULL,
  `mp_idempotency_key` char(36) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `mp_preference_id` varchar(255) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `mp_payment_id` varchar(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `orden_items`
--

CREATE TABLE `orden_items` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `orden_id` bigint(20) UNSIGNED NOT NULL,
  `producto_id` bigint(20) UNSIGNED NOT NULL,
  `cantidad` int(10) UNSIGNED NOT NULL,
  `precio_unitario` int(10) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `payment_logs`
--

CREATE TABLE `payment_logs` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `event_id` bigint(20) UNSIGNED NOT NULL,
  `orden_id` bigint(20) UNSIGNED DEFAULT NULL,
  `mp_payment_id` varchar(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `status` varchar(64) NOT NULL,
  `status_detail` varchar(255) NOT NULL,
  `raw_payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`raw_payload`)),
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `payment_receipts`
--

CREATE TABLE `payment_receipts` (
  `order_id` bigint(20) UNSIGNED NOT NULL,
  `status` enum('pending','sending','sent') NOT NULL DEFAULT 'pending',
  `attempts` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `available_at` datetime NOT NULL DEFAULT current_timestamp(),
  `locked_until` datetime DEFAULT NULL,
  `sent_at` datetime DEFAULT NULL,
  `last_error` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `productos`
--

CREATE TABLE `productos` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `sku` varchar(80) NOT NULL,
  `nombre` varchar(160) NOT NULL,
  `descripcion` text NOT NULL,
  `precio` int(10) UNSIGNED NOT NULL,
  `stock` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `imagen_url` varchar(500) DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `productos`
--

INSERT INTO `productos` (`id`, `sku`, `nombre`, `descripcion`, `precio`, `stock`, `imagen_url`, `activo`, `creado_en`) VALUES
(1, 'plan-membership-monthly', 'Membresía Woman Lab (Mensual)', 'Acceso a la zona de musculación y cardio, app de rutinas, lockers y duchas.', 336000, 999999, 'assets/images/hero_gym.png', 1, '2026-12-05 13:40:32'),
(2, 'plan-membership-quarterly', 'Membresía Woman Lab (Trimestral)', 'Acceso trimestral al gimnasio.', 105000, 999999, 'assets/images/hero_gym.png', 1, '2026-12-05 13:40:32'),
(3, 'plan-membership-semiannual', 'Membresía Woman Lab (Semestral)', 'Acceso semestral al gimnasio.', 192000, 999999, 'assets/images/hero_gym.png', 1, '2026-12-05 13:40:32'),
(4, 'plan-membership-annual', 'Membresía Woman Lab (Anual)', 'Acceso anual al gimnasio.', 336000, 999999, 'assets/images/hero_gym.png', 1, '2026-12-05 13:40:32'),
(5, 'serv-nutricion', 'Asesoría Nutricionista Deportivo', 'Sesión de asesoría nutricional deportiva.', 30000, 999999, 'assets/images/nutrition.png', 1, '2026-12-05 13:40:32'),
(6, 'serv-kinesiologia', 'Sesión Kinesiología & Fisioterapia', 'Sesión de kinesiología y fisioterapia.', 38000, 999999, 'assets/images/kinesiology.png', 1, '2026-12-05 13:40:32'),
(7, 'product-water-sparkling', 'Agua Cachantun gasificada', 'Agua gasificada.', 1500, 100, 'assets/images/hero_gym.png', 1, '2026-12-05 13:40:32'),
(8, 'product-gatorade', 'Gatorade', 'Bebida isotónica.', 2500, 100, 'assets/images/hero_gym.png', 1, '2026-12-05 13:40:32'),
(9, 'product-gatorade-zero', 'Gatorade Zero', 'Bebida isotónica sin azúcar.', 3000, 100, 'assets/images/hero_gym.png', 1, '2026-12-05 13:40:32'),
(10, 'product-gatorlit-recover', 'Gatorlit Recover', 'Bebida isotónica.', 3000, 100, 'assets/images/hero_gym.png', 1, '2026-12-05 13:40:32'),
(11, 'product-redbull-250ml', 'Redbull 250 ml', 'Lata de 250 ml.', 2500, 100, 'assets/images/hero_gym.png', 1, '2026-12-05 13:40:32'),
(12, 'product-botella-teal-1500', 'Botella Deportiva Teal 1.5 L', 'Botella con bombilla, asa y bola mezcladora. Marcas de hidratación por hora.', 6000, 100, 'assets/images/products/botella-teal-2.png', 1, '2026-12-05 13:40:32'),
(13, 'product-botella-gris-proud', 'Botella Deportiva Gris \"Proud\"', 'Botella de gran capacidad con asa de transporte, bombilla y medidor en ml.', 6000, 100, 'assets/images/products/botella-gris-2.png', 1, '2026-12-05 13:40:32'),
(14, 'plan-personalizado-4vecesporsemana', 'Plan personalizado 4 veces por semana.', '- Entrenamiento personalizado: adecuado a tus objetivos y tu salud.\n- Kinesiologia: para prevenir lesiones y mejorar tu rendimiento.\n- Plan nutricional: guiado por profesionales.\n- Total de clases al mes: 16 clases.\nEl plan personalizado, incluye seguimiento constante para que logres tus objetivos. Con el apoyo de nuestro equipo de profesionales.', 180000, 1000, NULL, 0, '2026-12-05 19:44:34');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `site_content`
--

CREATE TABLE `site_content` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `section` enum('membership','staff','service','contact') NOT NULL,
  `slug` varchar(80) NOT NULL,
  `title` varchar(160) NOT NULL,
  `description` text NOT NULL,
  `es_promocion` tinyint(1) NOT NULL DEFAULT 0,
  `price` int(10) UNSIGNED DEFAULT NULL,
  `product_sku` varchar(80) DEFAULT NULL,
  `image_url` varchar(500) DEFAULT NULL,
  `link_url` varchar(500) DEFAULT NULL,
  `details_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`details_json`)),
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `actualizado_en` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `site_content`
--

INSERT INTO `site_content` (`id`, `section`, `slug`, `title`, `description`, `es_promocion`, `price`, `product_sku`, `image_url`, `link_url`, `details_json`, `sort_order`, `activo`, `actualizado_en`) VALUES
(1, 'membership', 'mama-hija-diciembre', '¡MAMÁ E HIJA, ENTRENEN JUNTAS!', 'En Woman Lab creemos que nunca es tarde para comenzar a cuidarse. Durante diciembre tienes una promoción especial para compartir tiempo de calidad y construir hábitos saludables. Consulta por WhatsApp la disponibilidad.', 1, 59990, NULL, NULL, 'https://wa.me/message/ETH2YQ3YBNFMC1', '{\"term\":\"2 membresías · diciembre\",\"button_text\":\"Consultar disponibilidad por WhatsApp\",\"features\":[\"Entrenen juntas\",\"Motívense mutuamente\",\"Compartan tiempo de calidad\",\"Construyan hábitos saludables\",\"Promoción válida durante diciembre\"]}', 65, 1, '2026-12-05 16:45:19'),
(2, 'membership', 'inauguracion-salon-elite', '¡INAUGURAMOS Y TENEMOS UN REGALO PARA TI!', 'Al contratar tu membresía mensual de $40.000 durante el día de inauguración, recibe un regalo especial de Salón Elite: permanente de manos o pies, o lavado + brushing. Consulta por WhatsApp la disponibilidad.', 1, 40000, NULL, NULL, 'https://wa.me/message/ETH2YQ3YBNFMC1', '{\"term\":\"día de inauguración · 10 de diciembre\",\"button_text\":\"Consultar disponibilidad por WhatsApp\",\"features\":[\"Membresía mensual de $40.000\",\"Permanente de manos o pies\",\"Lavado + brushing\",\"Promoción exclusiva y válida solo físicamente el 10 de diciembre\"]}', 70, 1, '2026-12-05 16:45:19'),
(3, 'membership', 'monthly', 'Membresía Woman Lab (Mensual)', 'Acceso a la zona de musculación y cardio, app de rutinas, lockers y duchas.', 0, 336000, 'plan-membership-monthly', NULL, NULL, '{\"display_title\":\"Membresía Únicas\",\"term\":\"mes\",\"category\":\"training\",\"features\":[\"Pase libre zona musculación & cardio\",\"Acceso libre al gimnasio, sin limitacion de horario.\"]}', 10, 1, '2026-12-06 16:04:49'),
(4, 'membership', 'quarterly', 'Membresía Woman Lab (Trimestral)', 'Acceso trimestral al gimnasio.', 0, 105000, 'plan-membership-monthly', NULL, NULL, '{\"term\":\"semestre\"}', 20, 1, '2026-12-06 15:44:39'),
(5, 'membership', 'semiannual', 'Membresía Woman Lab (Semestral)', 'Acceso semestral al gimnasio.', 0, 192000, 'plan-membership-monthly', NULL, NULL, '{\"term\":\"semestre\"}', 30, 1, '2026-12-06 15:44:48'),
(6, 'membership', 'annual', 'Membresía Woman Lab (Anual)', 'Acceso anual al gimnasio.', 0, 336000, 'plan-membership-monthly', NULL, NULL, '{\"term\":\"año\"}', 40, 1, '2026-12-06 15:44:56'),
(7, 'membership', 'active-50', 'Mujer Activa 50+', 'Una mensualidad especial para mujeres desde los 50 años.', 1, 25000, NULL, NULL, 'https://wa.me/message/ETH2YQ3YBNFMC1', '{\"term\":\"mes\",\"button_text\":\"Consultar este plan\",\"features\":[\"Lunes a viernes: 12:30 a 15:30\",\"Sábados: 09:00 a 15:00\"]}', 50, 1, '2026-12-05 16:45:19'),
(8, 'membership', 'amigas', 'Plan Amigas', 'Entrena junto a tu amiga y obtengan un precio especial.', 1, 30000, NULL, NULL, 'https://wa.me/message/ETH2YQ3YBNFMC1', '{\"term\":\"persona al mes\",\"button_text\":\"Consultar plan para dos\",\"features\":[\"Lunes a viernes: 07:00 a 22:00\",\"Sábados: 09:00 a 15:00\"]}', 60, 1, '2026-12-05 16:45:19'),
(9, 'contact', 'address', 'Dirección', 'Av. Michimalonco 1231, San Pedro de la Paz', 0, NULL, NULL, NULL, 'https://www.google.com/maps/search/?api=1&query=Av.+Michimalonco+1231,+San+Pedro+de+la+Paz', '{}', 10, 1, '2026-12-05 13:40:32'),
(10, 'contact', 'whatsapp', 'WhatsApp', 'WhatsApp Directo', 0, NULL, NULL, NULL, 'https://wa.me/message/ETH2YQ3YBNFMC1', '{}', 20, 1, '2026-12-05 13:40:32'),
(11, 'contact', 'instagram', 'Instagram', '@womanlab.cl', 0, NULL, NULL, NULL, 'https://www.instagram.com/womanlab.cl/', '{}', 30, 1, '2026-12-05 13:40:32'),
(14, 'membership', 'promocion-diciembre-6sesiones', 'Personalizados 2:1', 'Promoción válida durante el mes de diciembre. Consultar disponibilidad mediante Whastapp.', 1, 160000, NULL, NULL, 'https://wa.me/message/ETH2YQ3YBNFMC1', '{\"category\":\"training\",\"features\":[\"NUEVO EN WOMAN LAB! PERSONALIZADOS 2:1\",\"¡Entrenar acompañada ahora es posible!\",\"En Woman Lab incorporamos entrenamientos personalizados 2:1 junto a nuestra kinesióloga, donde podrás compartir tus sesiones con una amiga, familiar o compañera de entrenamiento.\",\"🏋️‍♀️ Entrenamiento para dos personas. 💜 Supervisión de kinesióloga. 🎯 Trabajo orientado a objetivos individuales. ✨ Entrenamiento acompañado y adaptado a las necesidades de cada persona.\",\"* 6 sesiones: $165.000\",\"Promoción válida durante el mes de diciembre. Consultar disponibilidad mediante Whastapp.\"]}', 0, 1, '2026-12-06 11:16:37'),
(60, 'membership', 'promocion-diciembre-8sesiones', 'Personalizado 2:1', 'Promoción válida durante el mes de diciembre. Consultar disponibilidad mediante Whastapp', 1, 210000, NULL, NULL, 'https://wa.me/message/ETH2YQ3YBNFMC1', '{\"classes\":\"8\",\"features\":[\"¡NUEVO EN WOMAN LAB! PERSONALIZADOS 2:1\",\"¡Entrenar acompañada ahora es posible!\",\"En Woman Lab incorporamos entrenamientos personalizados 2:1 junto a nuestra kinesióloga, donde podrás compartir tus sesiones con una amiga, familiar o compañera de entrenamiento.\",\"🏋️‍♀️ Entrenamiento para dos personas. 💜 Supervisión de kinesióloga. 🎯 Trabajo orientado a objetivos individuales. ✨ Entrenamiento acompañado y adaptado a las necesidades de cada persona.\",\"8 sesiones.\",\"Promoción válida durante el mes de diciembre. Consultar disponibilidad mediante Whastapp.\"]}', 0, 1, '2026-12-05 20:10:56'),
(61, 'membership', 'promocion-diciembre-10sesiones', 'Promociones 2:1', 'Promoción válida durante diciembre, consultar disponibilidad a través de Whastapp.', 1, 240000, NULL, NULL, 'https://wa.me/message/ETH2YQ3YBNFMC1', '{\"category\":\"training\",\"features\":[\"¡NUEVO EN WOMAN LAB! PERSONALIZADOS 2:1\",\"¡Entrenar acompañada ahora es posible!\",\"En Woman Lab incorporamos entrenamientos personalizados 2:1 junto a nuestra kinesióloga, donde podrás compartir tus sesiones con una amiga, familiar o compañera de entrenamiento.\",\"🏋️‍♀️ Entrenamiento para dos personas. 💜 Supervisión de kinesióloga. 🎯 Trabajo orientado a objetivos individuales. ✨ Entrenamiento acompañado y adaptado a las necesidades de cada persona.\",\"10 sesiones: $240.000\",\"Promoción válida durante diciembre, consultar disponibilidad a través de whastapp.\"]}', 0, 1, '2026-12-05 20:09:07'),
(62, 'membership', 'promocion-diciembre-12sesiones', 'Personalizados 2:1', 'Promoción válida durante el mes de diciembre. Consultar disponibilidad mediante Whastapp.', 1, 270000, NULL, NULL, 'https://wa.me/message/ETH2YQ3YBNFMC1', '{\"category\":\"training\",\"features\":[\"💜 ¡NUEVO EN WOMAN LAB! PERSONALIZADOS 2:1\",\"¡Entrenar acompañada ahora es posible!\",\"En Woman Lab incorporamos entrenamientos personalizados 2:1 junto a nuestra kinesióloga, donde podrás compartir tus sesiones con una amiga, familiar o compañera de entrenamiento.\",\"🏋️‍♀️ Entrenamiento para dos personas. 💜 Supervisión de kinesióloga. 🎯 Trabajo orientado a objetivos individuales. ✨ Entrenamiento acompañado y adaptado a las necesidades de cada persona.\",\"12 sesiones\",\"Promoción válida durante el mes de diciembre. Consultar disponibilidad mediante Whastapp.\"]}', 0, 1, '2026-12-05 20:09:17'),
(63, 'membership', 'promocion-diciembre-16sesiones', 'Personalizados 2:1', 'Promoción válida durante el mes de diciembre. Consultar disponibilidad mediante Whastapp.', 1, 360000, NULL, NULL, NULL, '{\"features\":[\"NUEVO EN WOMAN LAB! PERSONALIZADOS 2:1\",\"¡Entrenar acompañada ahora es posible!\",\"En Woman Lab incorporamos entrenamientos personalizados 2:1 junto a nuestra kinesióloga, donde podrás compartir tus sesiones con una amiga, familiar o compañera de entrenamiento.\",\"🏋️‍♀️ Entrenamiento para dos personas. 💜 Supervisión de kinesióloga. 🎯 Trabajo orientado a objetivos individuales. ✨ Entrenamiento acompañado y adaptado a las necesidades de cada persona.\",\"* 16 sesiones: $360.000\",\"Promoción válida durante el mes de diciembre. Consultar disponibilidad mediante Whastapp.\"]}', 0, 1, '2026-12-05 17:47:15'),
(64, 'membership', 'promocion-diciembre-20sesiones', 'Personalizados 2:1', 'Promoción válida durante el mes de diciembre. Consultar disponibilidad mediante Whastapp.', 1, 410000, NULL, NULL, NULL, '{\"features\":[\"NUEVO EN WOMAN LAB! PERSONALIZADOS 2:1\",\"¡Entrenar acompañada ahora es posible!\",\"En Woman Lab incorporamos entrenamientos personalizados 2:1 junto a nuestra kinesióloga, donde podrás compartir tus sesiones con una amiga, familiar o compañera de entrenamiento.\",\"🏋️‍♀️ Entrenamiento para dos personas. 💜 Supervisión de kinesióloga. 🎯 Trabajo orientado a objetivos individuales. ✨ Entrenamiento acompañado y adaptado a las necesidades de cada persona.\",\"* 20 sesiones: $410.000\",\"Promoción válida durante el mes de diciembre. Consultar disponibilidad mediante Whastapp.\"]}', 0, 1, '2026-12-05 17:58:10'),
(65, 'membership', 'plan-personalizado-2vecesporsemana', 'Plan personalizado 2 veces por semana.', '', 0, 140000, NULL, NULL, NULL, '{\"category\":\"training\",\"features\":[\"- Entrenamiento personalizado: adecuado a tus objetivos y tu salud.\",\"- Kinesiologia: para prevenir lesiones y mejorar tu rendimiento.\",\"- Plan nutricional: guiado por profesionales.\",\"- Total de clases al mes: 8 clases.\",\"El plan personalizado, incluye seguimiento constante para que logres tus objetivos. Con el apoyo de nuestro equipo de profesionales.\"]}', 0, 1, '2026-12-05 19:35:46'),
(66, 'membership', 'plan-personalizado-3vecesporsemana', 'Plan personalizado 3 veces por semana.', '', 0, 160000, NULL, NULL, NULL, '{\"category\":\"training\",\"features\":[\"- Entrenamiento personalizado: adecuado a tus objetivos y tu salud.\",\"- Kinesiologia: para prevenir lesiones y mejorar tu rendimiento.\",\"- Plan nutricional: guiado por profesionales.\",\"- Total de clases: 16 clases al mes.\",\"El plan personalizado, incluye seguimiento constante para que logres tus objetivos. Con el apoyo de nuestro equipo de profesionales.\"]}', 0, 1, '2026-12-05 19:37:47'),
(67, 'membership', 'plan-personalizado-4vecesporsemana', 'Plan personalizado 4 veces por semana.', '', 0, 180000, NULL, NULL, 'https://wa.me/message/ETH2YQ3YBNFMC1', '{\"category\":\"training\",\"features\":[\"- Entrenamiento personalizado: adecuado a tus objetivos y tu salud.\",\"- Kinesiologia: para prevenir lesiones y mejorar tu rendimiento.\",\"- Plan nutricional: guiado por profesionales.\",\"- Total de clases al mes: 16 clases.\",\"El plan personalizado, incluye seguimiento constante para que logres tus objetivos. Con el apoyo de nuestro equipo de profesionales.\"]}', 0, 1, '2026-12-05 20:09:49');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `usuarios`
--

CREATE TABLE `usuarios` (
  `id` bigint(20) UNSIGNED NOT NULL,
  `nombre` varchar(120) NOT NULL,
  `email` varchar(190) NOT NULL,
  `telefono` varchar(40) NOT NULL DEFAULT '',
  `direccion` varchar(255) NOT NULL DEFAULT '',
  `password_hash` varchar(255) NOT NULL,
  `rol` enum('cliente','admin') NOT NULL DEFAULT 'cliente',
  `token_verificacion` char(64) DEFAULT NULL,
  `token_verificacion_expira_en` datetime DEFAULT NULL,
  `email_verificado_en` datetime DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `creado_en` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `usuarios`
--

INSERT INTO `usuarios` (`id`, `nombre`, `email`, `telefono`, `direccion`, `password_hash`, `rol`, `token_verificacion`, `token_verificacion_expira_en`, `email_verificado_en`, `activo`, `creado_en`) VALUES
(1, 'Admin de pruebas', 'admin@example.test', '', '', '$2y$12$.lDn1j7FHeW7DH2ith2E6eYqK/p4tPwaVRdLcrYmSXhC1pYqEYhea', 'admin', NULL, NULL, '2026-12-05 13:40:32', 1, '2026-12-05 13:40:32'),
(2, 'Bati jose', 'teteangarita121194@gmail.com', '935926171', 'calle tres norte', '$2y$10$LHSVG54SaIInTvDy/gsgKOdVW5UNqDCn9PJFROmbIZqR1Zn4f5DYi', 'cliente', '7f3c7b2d03d714746f70ed9bdc845e48883649994ee1b1f0b1885355c57265ba', '2026-12-06 20:59:27', NULL, 1, '2026-12-05 20:59:27');

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `mp_checkout_attempts`
--
ALTER TABLE `mp_checkout_attempts`
  ADD PRIMARY KEY (`request_key`),
  ADD UNIQUE KEY `uq_checkout_attempt_order` (`orden_id`);

--
-- Indices de la tabla `mp_webhook_events`
--
ALTER TABLE `mp_webhook_events`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_mp_event_request` (`request_id`),
  ADD KEY `ix_mp_events_pending` (`processed_at`,`available_at`,`locked_until`);

--
-- Indices de la tabla `ordenes`
--
ALTER TABLE `ordenes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_ordenes_codigo` (`codigo_orden`),
  ADD UNIQUE KEY `uq_ordenes_tuu_transaction` (`tuu_transaction_id`),
  ADD UNIQUE KEY `uq_ordenes_mp_idempotency` (`mp_idempotency_key`),
  ADD UNIQUE KEY `uq_ordenes_mp_payment` (`mp_payment_id`),
  ADD KEY `ix_ordenes_estado_expira` (`estado`,`expira_en`),
  ADD KEY `ix_ordenes_email_creado` (`cliente_email`,`creado_en`),
  ADD KEY `fk_ordenes_usuario` (`usuario_id`);

--
-- Indices de la tabla `orden_items`
--
ALTER TABLE `orden_items`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_orden_items_producto` (`orden_id`,`producto_id`),
  ADD KEY `fk_orden_items_producto` (`producto_id`);

--
-- Indices de la tabla `payment_logs`
--
ALTER TABLE `payment_logs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_payment_logs_event` (`event_id`),
  ADD KEY `ix_payment_logs_payment` (`mp_payment_id`),
  ADD KEY `fk_payment_logs_orden` (`orden_id`);

--
-- Indices de la tabla `payment_receipts`
--
ALTER TABLE `payment_receipts`
  ADD PRIMARY KEY (`order_id`),
  ADD KEY `ix_payment_receipts_status_available` (`status`,`available_at`);

--
-- Indices de la tabla `productos`
--
ALTER TABLE `productos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_productos_sku` (`sku`),
  ADD KEY `ix_productos_activo` (`activo`);

--
-- Indices de la tabla `site_content`
--
ALTER TABLE `site_content`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_site_content_section_slug` (`section`,`slug`),
  ADD KEY `ix_site_content_section_active_sort` (`section`,`activo`,`sort_order`),
  ADD KEY `ix_site_content_section_promo_active` (`section`,`es_promocion`,`activo`),
  ADD KEY `fk_site_content_product_sku` (`product_sku`);

--
-- Indices de la tabla `usuarios`
--
ALTER TABLE `usuarios`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_usuarios_email` (`email`),
  ADD UNIQUE KEY `uq_usuarios_token_verificacion` (`token_verificacion`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `mp_webhook_events`
--
ALTER TABLE `mp_webhook_events`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `ordenes`
--
ALTER TABLE `ordenes`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `orden_items`
--
ALTER TABLE `orden_items`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `payment_logs`
--
ALTER TABLE `payment_logs`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `productos`
--
ALTER TABLE `productos`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- AUTO_INCREMENT de la tabla `site_content`
--
ALTER TABLE `site_content`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=68;

--
-- AUTO_INCREMENT de la tabla `usuarios`
--
ALTER TABLE `usuarios`
  MODIFY `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- Restricciones para tablas volcadas
--

--
-- Filtros para la tabla `mp_checkout_attempts`
--
ALTER TABLE `mp_checkout_attempts`
  ADD CONSTRAINT `fk_mp_checkout_order` FOREIGN KEY (`orden_id`) REFERENCES `ordenes` (`id`);

--
-- Filtros para la tabla `ordenes`
--
ALTER TABLE `ordenes`
  ADD CONSTRAINT `fk_ordenes_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL;

--
-- Filtros para la tabla `orden_items`
--
ALTER TABLE `orden_items`
  ADD CONSTRAINT `fk_orden_items_orden` FOREIGN KEY (`orden_id`) REFERENCES `ordenes` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_orden_items_producto` FOREIGN KEY (`producto_id`) REFERENCES `productos` (`id`);

--
-- Filtros para la tabla `payment_logs`
--
ALTER TABLE `payment_logs`
  ADD CONSTRAINT `fk_payment_logs_event` FOREIGN KEY (`event_id`) REFERENCES `mp_webhook_events` (`id`),
  ADD CONSTRAINT `fk_payment_logs_orden` FOREIGN KEY (`orden_id`) REFERENCES `ordenes` (`id`) ON DELETE SET NULL;

--
-- Filtros para la tabla `payment_receipts`
--
ALTER TABLE `payment_receipts`
  ADD CONSTRAINT `fk_payment_receipts_order` FOREIGN KEY (`order_id`) REFERENCES `ordenes` (`id`) ON DELETE CASCADE;

--
-- Filtros para la tabla `site_content`
--
ALTER TABLE `site_content`
  ADD CONSTRAINT `fk_site_content_product_sku` FOREIGN KEY (`product_sku`) REFERENCES `productos` (`sku`) ON DELETE SET NULL ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
