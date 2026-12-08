<?php
/**
 * Instalador del módulo de soporte.
 * Crea config.php, las tablas y el primer administrador.
 * BORRE ESTE ARCHIVO DESPUÉS DE INSTALAR.
 */
declare(strict_types=1);
require __DIR__ . '/includes/schema.php';

$configFile = __DIR__ . '/config.php';
$errors = [];
$done = false;

if (is_file($configFile)) {
    $cfg = require $configFile;
    try {
        $pdo = new PDO("mysql:host={$cfg['db']['host']};dbname={$cfg['db']['name']};charset=utf8mb4", $cfg['db']['user'], $cfg['db']['pass']);
        $has = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'sp_agents'")->fetchColumn();
        if ($has && (int)$pdo->query('SELECT COUNT(*) FROM sp_agents')->fetchColumn() > 0) {
            // Actualiza estructura si hiciera falta y bloquea reinstalación.
            sp_install_schema($pdo);
            http_response_code(403);
            exit('El módulo ya está instalado. Por seguridad, elimine install.php del servidor.');
        }
    } catch (Throwable $e) {
        // config inválida: permitir reinstalar
    }
}

function v(string $k, string $d = ''): string
{
    return htmlspecialchars((string)($_POST[$k] ?? $d), ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $db = [
        'host' => trim($_POST['db_host'] ?? 'localhost'),
        'name' => trim($_POST['db_name'] ?? ''),
        'user' => trim($_POST['db_user'] ?? ''),
        'pass' => (string)($_POST['db_pass'] ?? ''),
        'charset' => 'utf8mb4',
    ];
    $nombre = trim($_POST['admin_nombre'] ?? '');
    $email = strtolower(trim($_POST['admin_email'] ?? ''));
    $pass = (string)($_POST['admin_pass'] ?? '');

    if ($db['name'] === '' || $db['user'] === '') {
        $errors[] = 'Indique el nombre y el usuario de la base de datos.';
    }
    if ($nombre === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Indique el nombre y un correo válido para el administrador.';
    }
    if (strlen($pass) < 8) {
        $errors[] = 'La contraseña del administrador debe tener al menos 8 caracteres.';
    }

    if (!$errors) {
        try {
            $pdo = new PDO("mysql:host={$db['host']};dbname={$db['name']};charset=utf8mb4", $db['user'], $db['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            sp_install_schema($pdo);
            $st = $pdo->prepare('INSERT INTO sp_agents (nombre, email, password_hash, rol, activo, creado_en) VALUES (?, ?, ?, "admin", 1, NOW())
                                 ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), rol = "admin", activo = 1');
            $st->execute([$nombre, $email, password_hash($pass, PASSWORD_DEFAULT)]);

            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $base = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/');
            $config = [
                'db'        => $db,
                'base_url'  => $base,
                'app_key'   => bin2hex(random_bytes(32)),
                'timezone'  => 'America/Bogota',
            ];
            $php = "<?php\n// Generado por install.php el " . date('Y-m-d H:i') . ". No comparta este archivo.\nreturn " . var_export($config, true) . ";\n";
            if (file_put_contents($configFile, $php) === false) {
                $errors[] = 'No se pudo escribir config.php. Revise los permisos de la carpeta.';
            } else {
                @chmod($configFile, 0640);
                $done = true;
            }
        } catch (Throwable $e) {
            $errors[] = 'Error de base de datos: ' . $e->getMessage();
        }
    }
}
?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Instalar módulo de soporte</title>
<link rel="stylesheet" href="assets/app.css">
</head>
<body class="center-page">
<div class="card narrow">
  <h1>Instalar módulo de soporte</h1>
  <?php if ($done): ?>
    <div class="flash flash-ok">Instalación completada.</div>
    <p><strong>Importante:</strong> elimine ahora el archivo <code>install.php</code> desde el Administrador de archivos de cPanel.</p>
    <p>Luego entre a <a href="login.php">iniciar sesión</a> y configure el correo en <em>Configuración</em>.</p>
  <?php else: ?>
    <?php foreach ($errors as $er): ?><div class="flash flash-error"><?= htmlspecialchars($er) ?></div><?php endforeach; ?>
    <p class="muted">Cree primero una base de datos MySQL y su usuario en cPanel → <em>Bases de datos MySQL</em>. Puede usar la misma base del sistema de facturación: todas las tablas de este módulo empiezan por <code>sp_</code>.</p>
    <form method="post" class="form">
      <fieldset><legend>Base de datos</legend>
        <label>Servidor<input name="db_host" value="<?= v('db_host', 'localhost') ?>" required></label>
        <label>Nombre de la base<input name="db_name" value="<?= v('db_name') ?>" required></label>
        <label>Usuario<input name="db_user" value="<?= v('db_user') ?>" required></label>
        <label>Contraseña<input name="db_pass" type="password"></label>
      </fieldset>
      <fieldset><legend>Primer administrador</legend>
        <label>Nombre<input name="admin_nombre" value="<?= v('admin_nombre') ?>" required></label>
        <label>Correo (usuario de acceso)<input name="admin_email" type="email" value="<?= v('admin_email') ?>" required></label>
        <label>Contraseña (mín. 8)<input name="admin_pass" type="password" minlength="8" required></label>
      </fieldset>
      <button class="btn btn-primary">Instalar</button>
    </form>
  <?php endif; ?>
</div>
</body>
</html>
