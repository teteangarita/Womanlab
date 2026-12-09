<?php
declare(strict_types=1);

$corePath = require __DIR__ . '/api/_core_path.php';
require_once $corePath . '/config/bootstrap.php';
$basePath = womanlab_base_path();
$token = (string) ($_GET['token'] ?? '');
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="app-base-path" content="<?= htmlspecialchars($basePath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
  <title>Restablecer contraseña | Woman Lab</title>
  <link rel="stylesheet" href="<?= htmlspecialchars($basePath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>/css/index.css">
</head>
<body style="min-height:100vh; display:grid; place-items:center; padding:1.5rem;">
  <main class="glass-panel" style="width:min(440px, 100%); padding:2rem;">
    <a href="<?= htmlspecialchars($basePath ?: '/', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" style="color:var(--primary); text-decoration:none;">← Volver a Woman Lab</a>
    <h1 style="margin:1.25rem 0 0.5rem;">Restablecer contraseña</h1>
    <p style="color:var(--text-muted); margin-bottom:1.25rem;">Ingresa una contraseña nueva de al menos 12 caracteres.</p>

    <?php if (!preg_match('/^[a-f0-9]{64}$/', $token)): ?>
      <p role="alert" style="color:#fca5a5;">El enlace no es válido o ha expirado.</p>
    <?php else: ?>
      <form id="resetPasswordForm">
        <input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
        <div class="form-group">
          <label class="form-label" for="newPassword">Nueva contraseña</label>
          <input id="newPassword" name="password" type="password" class="form-control" autocomplete="new-password" minlength="12" maxlength="200" required>
        </div>
        <div class="form-group">
          <label class="form-label" for="confirmPassword">Confirmar contraseña</label>
          <input id="confirmPassword" name="password_confirmation" type="password" class="form-control" autocomplete="new-password" minlength="12" maxlength="200" required>
        </div>
        <p id="resetPasswordMessage" role="status" aria-live="polite" style="color:var(--text-muted); min-height:1.5rem;"></p>
        <button id="btnResetPassword" type="submit" class="btn btn-primary" style="width:100%; justify-content:center;">Guardar nueva contraseña</button>
      </form>
    <?php endif; ?>
  </main>

  <script>
    const resetForm = document.getElementById('resetPasswordForm');
    if (resetForm) {
      resetForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const message = document.getElementById('resetPasswordMessage');
        const button = document.getElementById('btnResetPassword');
        const data = new FormData(resetForm);
        const password = data.get('password');
        const confirmation = data.get('password_confirmation');

        if (password !== confirmation) {
          message.textContent = 'Las contraseñas no coinciden.';
          return;
        }

        button.disabled = true;
        message.textContent = 'Guardando contraseña…';
        const basePath = document.querySelector('meta[name="app-base-path"]')?.content || '';

        try {
          const response = await fetch(basePath + '/api/auth.php?action=reset-password', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
              token: data.get('token'),
              password,
              password_confirmation: confirmation
            })
          });
          const result = await response.json();
          if (!response.ok) throw new Error(result.message || result.error || 'No se pudo restablecer la contraseña.');
          message.style.color = '#86efac';
          message.textContent = result.message;
          resetForm.reset();
        } catch (error) {
          message.style.color = '#fca5a5';
          message.textContent = error.message;
        } finally {
          button.disabled = false;
        }
      });
    }
  </script>
</body>
</html>
