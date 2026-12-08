<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

if (current_agent()) {
    redirect('index.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $pass = (string)($_POST['password'] ?? '');

    // Freno simple a ataques de fuerza bruta (por sesión).
    $_SESSION['sp_login_fails'] = $_SESSION['sp_login_fails'] ?? 0;
    if ($_SESSION['sp_login_fails'] >= 5 && time() - ($_SESSION['sp_login_last'] ?? 0) < 300) {
        $error = 'Demasiados intentos fallidos. Espere 5 minutos.';
    } else {
        $a = q('SELECT * FROM sp_agents WHERE email = ? AND activo = 1', [$email])->fetch();
        if ($a && password_verify($pass, $a['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['sp_agent_id'] = (int)$a['id'];
            $_SESSION['sp_login_fails'] = 0;
            redirect('index.php');
        }
        $_SESSION['sp_login_fails']++;
        $_SESSION['sp_login_last'] = time();
        $error = 'Correo o contraseña incorrectos.';
    }
}
?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Soporte · Iniciar sesión</title>
<link rel="stylesheet" href="assets/app.css?v=<?= SP_VERSION ?>">
</head>
<body class="center-page">
<form method="post" class="card narrow form">
  <h1><span class="brand-mark">S</span> <?= e(setting('empresa_nombre', 'Soporte')) ?></h1>
  <p class="muted">Área de soporte · acceso de agentes</p>
  <?php if ($error): ?><div class="flash flash-error"><?= e($error) ?></div><?php endif; ?>
  <?= csrf_field() ?>
  <label>Correo<input type="email" name="email" required autofocus value="<?= e($_POST['email'] ?? '') ?>"></label>
  <label>Contraseña<input type="password" name="password" required></label>
  <button class="btn btn-primary">Entrar</button>
</form>
</body>
</html>
