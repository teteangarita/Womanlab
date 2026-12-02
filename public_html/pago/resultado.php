<?php
declare(strict_types=1);

$scriptPath = (string) (parse_url($_SERVER['SCRIPT_NAME'] ?? '/', PHP_URL_PATH) ?: '/');
$basePath = preg_replace('~/pago/resultado\.php$~', '', $scriptPath) ?? '';
$basePath = rtrim($basePath, '/');
$base = htmlspecialchars($basePath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$cssVersion = (string) (filemtime(__DIR__ . '/../css/index.css') ?: 1);
$scriptVersion = (string) (filemtime(__DIR__ . '/../js/payment-result.js') ?: 1);

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title>Estado del pago | Woman Lab</title>
  <link rel="stylesheet" href="<?= $base ?>/css/index.css?v=<?= rawurlencode($cssVersion) ?>">
</head>
<body class="payment-result-page">
  <main class="payment-result-card">
    <a class="payment-result-brand" href="<?= $base ?>/">WOMAN <span>LAB</span></a>
    <div class="payment-result-icon" id="paymentIndicator" data-state="checking" aria-hidden="true"></div>
    <p class="payment-result-eyebrow" id="paymentEyebrow">ESTADO DE TU COMPRA</p>
    <h1 id="paymentTitle">Estamos confirmando tu pago</h1>
    <p class="payment-result-message" id="paymentMessage" role="status" aria-live="polite">
      Verificamos la transacción directamente con Mercado Pago. No necesitas volver a pagar.
    </p>
    <p class="payment-result-details" id="paymentDetails"></p>
    <a class="payment-result-home-link" href="<?= $base ?>/">Volver a Woman Lab</a>
    <noscript><p class="payment-result-message">Activa JavaScript para consultar el estado actualizado de tu compra.</p></noscript>
  </main>
  <script src="<?= $base ?>/js/payment-result.js?v=<?= rawurlencode($scriptVersion) ?>" defer></script>
</body>
</html>