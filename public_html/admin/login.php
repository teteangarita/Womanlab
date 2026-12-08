<?php
declare(strict_types=1);

$corePath = require dirname(__DIR__) . '/api/_core_path.php';
require_once $corePath . '/config/bootstrap.php';
$basePath = womanlab_base_path();
if (isset($_GET['email']) || isset($_GET['password'])) {
  header('Location: ' . $basePath . '/admin/login.php', true, 303);
  exit;
}
$user = WomanLab\Support\Auth::validatedUser();
if ($user && $user['rol'] === 'admin') {
  header('Location: ' . $basePath . '/admin/');
    exit;
}
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="app-base-path" content="<?= htmlspecialchars($basePath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
  <title>Administración | Woman Lab</title>
  <link rel="stylesheet" href="<?= htmlspecialchars($basePath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>/css/admin.css">
</head>
<body class="admin-auth-page">
  <main class="admin-auth-panel">
    <a class="admin-brand" href="<?= htmlspecialchars($basePath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>/">WOMAN <span>LAB</span></a>
    <h1>Administración</h1>
    <form id="adminLoginForm" method="post" action="<?= htmlspecialchars($basePath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>/api/auth.php?action=login">
      <label for="adminEmail">Correo</label>
      <input id="adminEmail" name="email" type="email" autocomplete="username" required>
      <label for="adminPassword">Contraseña</label>
      <input id="adminPassword" name="password" type="password" autocomplete="current-password" required>
      <p id="loginMessage" role="status" aria-live="polite"></p>
      <button type="submit">Ingresar</button>
    </form>
    <p><a href="<?= htmlspecialchars($basePath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>/?abrir_cuenta=1">Recuperar contraseña</a></p>
  </main>
  <script src="<?= htmlspecialchars($basePath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>/js/admin-login.js?v=20261208-1" defer></script>
</body>
</html>