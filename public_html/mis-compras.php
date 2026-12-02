<?php
declare(strict_types=1);

$scriptPath = (string) (parse_url($_SERVER['SCRIPT_NAME'] ?? '/', PHP_URL_PATH) ?: '/');
$basePath = preg_replace('~/mis-compras\.php$~', '', $scriptPath) ?? '';
$basePath = rtrim($basePath, '/');
$base = htmlspecialchars($basePath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$cssVersion = (string) (filemtime(__DIR__ . '/css/index.css') ?: 1);
$scriptVersion = (string) (filemtime(__DIR__ . '/js/my-orders.js') ?: 1);

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title>Mis compras | Woman Lab</title>
  <link rel="stylesheet" href="<?= $base ?>/css/index.css?v=<?= rawurlencode($cssVersion) ?>">
</head>
<body class="customer-orders-page">
  <header class="customer-orders-page-header container">
    <a class="brand-logo" href="<?= $base ?>/">
      <img src="<?= $base ?>/assets/images/woman_lab_logo.png" alt="" class="header-logo-img">
      WOMAN <span>LAB</span>
    </a>
    <a class="btn btn-secondary" href="<?= $base ?>/">Volver a Woman Lab</a>
  </header>
  <main>
    <section class="customer-orders-section" aria-labelledby="customerOrdersTitle">
      <div class="container">
        <div class="customer-orders-header glass-panel">
          <div>
            <p class="customer-orders-eyebrow">TU CUENTA</p>
            <h1 id="customerOrdersTitle">Mis compras</h1>
            <p id="ordersWelcome">Consulta el estado y el detalle de tus pedidos.</p>
          </div>
        </div>
        <p class="customer-orders-message" id="ordersMessage" role="status" aria-live="polite">Cargando tus compras…</p>
        <div class="customer-orders-list" id="ordersList"></div>
      </div>
    </section>
  </main>
  <script src="<?= $base ?>/js/my-orders.js?v=<?= rawurlencode($scriptVersion) ?>" defer></script>
</body>
</html>
