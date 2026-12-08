<?php
declare(strict_types=1);

/* ---------- Base de datos ---------- */

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            cfg('db.host', 'localhost'),
            cfg('db.name'),
            cfg('db.charset', 'utf8mb4')
        );
        if (cfg('db.port')) {
            $dsn .= ';port=' . (int)cfg('db.port');
        }
        $pdo = new PDO($dsn, (string)cfg('db.user'), (string)cfg('db.pass'), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

/* ---------- Ajustes (clave/valor) ---------- */

function setting(string $key, $default = '')
{
    static $cache = null;
    if ($cache === null || $key === '__reload__') {
        $cache = [];
        foreach (q('SELECT clave, valor FROM sp_settings')->fetchAll() as $r) {
            $cache[$r['clave']] = $r['valor'];
        }
        if ($key === '__reload__') {
            return null;
        }
    }
    return array_key_exists($key, $cache) && $cache[$key] !== null ? $cache[$key] : $default;
}

function setting_set(string $key, ?string $value): void
{
    q('INSERT INTO sp_settings (clave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)', [$key, $value]);
    setting('__reload__');
}

/** Contraseñas de correo: se guardan cifradas con la app_key de config.php. */
function secret_encrypt(string $plain): string
{
    if ($plain === '') {
        return '';
    }
    $key = hash('sha256', (string)cfg('app_key'), true);
    $iv = random_bytes(16);
    $enc = openssl_encrypt($plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    $mac = hash_hmac('sha256', $iv . $enc, $key, true);
    return base64_encode($iv . $mac . $enc);
}

function secret_decrypt(string $stored): string
{
    if ($stored === '') {
        return '';
    }
    $raw = base64_decode($stored, true);
    if ($raw === false || strlen($raw) < 48) {
        return '';
    }
    $key = hash('sha256', (string)cfg('app_key'), true);
    $iv = substr($raw, 0, 16);
    $mac = substr($raw, 16, 32);
    $enc = substr($raw, 48);
    if (!hash_equals(hash_hmac('sha256', $iv . $enc, $key, true), $mac)) {
        return '';
    }
    $out = openssl_decrypt($enc, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    return $out === false ? '' : $out;
}

function setting_secret(string $key): string
{
    return secret_decrypt((string)setting($key, ''));
}

/* ---------- Salida / seguridad ---------- */

function e($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['sp_csrf'])) {
        $_SESSION['sp_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['sp_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $t = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        http_response_code(400);
        exit('Token de seguridad inválido. Recargue la página e intente de nuevo.');
    }
}

function flash(string $type, string $msg): void
{
    $_SESSION['sp_flash'][] = [$type, $msg];
}

function flashes(): array
{
    $f = $_SESSION['sp_flash'] ?? [];
    unset($_SESSION['sp_flash']);
    return $f;
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/* ---------- Autenticación ---------- */

function current_agent(): ?array
{
    static $agent = false;
    if ($agent === false) {
        $agent = null;
        if (!empty($_SESSION['sp_agent_id'])) {
            $a = q('SELECT * FROM sp_agents WHERE id = ? AND activo = 1', [(int)$_SESSION['sp_agent_id']])->fetch();
            $agent = $a ?: null;
        }
    }
    return $agent;
}

function require_login(): array
{
    $a = current_agent();
    if (!$a) {
        redirect('login.php');
    }
    return $a;
}

function require_admin(): array
{
    $a = require_login();
    if ($a['rol'] !== 'admin') {
        http_response_code(403);
        exit('Solo un administrador puede acceder a esta sección.');
    }
    return $a;
}

/* ---------- Dominio ---------- */

function estados(): array
{
    return [
        'nuevo'             => 'Nuevo',
        'abierto'           => 'Abierto',
        'en_progreso'       => 'En progreso',
        'esperando_cliente' => 'Esperando cliente',
        'cerrado'           => 'Cerrado',
    ];
}

function prioridades(): array
{
    return ['baja' => 'Baja', 'normal' => 'Normal', 'alta' => 'Alta', 'urgente' => 'Urgente'];
}

function ticket_numero(int $id): string
{
    return str_pad((string)$id, 6, '0', STR_PAD_LEFT);
}

function hace(?string $fecha): string
{
    if (!$fecha) {
        return '—';
    }
    $s = time() - strtotime($fecha);
    if ($s < 60) {
        return 'hace un momento';
    }
    if ($s < 3600) {
        return 'hace ' . floor($s / 60) . ' min';
    }
    if ($s < 86400) {
        return 'hace ' . floor($s / 3600) . ' h';
    }
    $d = (int)floor($s / 86400);
    return 'hace ' . $d . ($d === 1 ? ' día' : ' días');
}

function fecha(?string $f): string
{
    return $f ? date('d/m/Y H:i', strtotime($f)) : '—';
}

function agents_activos(): array
{
    return q('SELECT id, nombre, email FROM sp_agents WHERE activo = 1 ORDER BY nombre')->fetchAll();
}

function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---------- Plantillas de página ---------- */

function page_header(string $title, string $active = ''): void
{
    $agent = current_agent();
    $empresa = setting('empresa_nombre', 'Soporte');
    $nav = [
        'index.php'      => 'Tablero',
        'nuevo.php'      => 'Nuevo ticket',
        'plantillas.php' => 'Respuestas automáticas',
        'ajustes.php'    => 'Configuración',
    ];
    ?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
<title><?= e($title) ?> · <?= e($empresa) ?></title>
<link rel="stylesheet" href="assets/app.css?v=<?= SP_VERSION ?>">
</head>
<body>
<header class="topbar">
  <a class="brand" href="index.php"><span class="brand-mark">S</span> <?= e($empresa) ?> <small>Soporte</small></a>
  <?php if ($agent): ?>
  <nav>
    <?php foreach ($nav as $href => $label): ?>
      <a href="<?= $href ?>" class="<?= $active === $href ? 'active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="user"><?= e($agent['nombre']) ?> · <a href="logout.php">Salir</a></div>
  <?php endif; ?>
</header>
<main>
<?php foreach (flashes() as [$type, $msg]): ?>
  <div class="flash flash-<?= e($type) ?>"><?= e($msg) ?></div>
<?php endforeach;
}

function page_footer(): void
{
    ?></main>
<script src="assets/app.js?v=<?= SP_VERSION ?>"></script>
</body>
</html><?php
}
