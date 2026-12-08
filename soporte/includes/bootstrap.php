<?php
/**
 * Módulo de Soporte - arranque común.
 * Compatible con PHP 7.4+ y MySQL 5.7+/MariaDB 10.3+.
 */
declare(strict_types=1);

define('SP_ROOT', dirname(__DIR__));
define('SP_VERSION', '1.0.0');

$spConfigFile = SP_ROOT . '/config.php';
if (!is_file($spConfigFile)) {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Falta config.php. Ejecute primero install.php desde el navegador.\n");
        exit(1);
    }
    header('Location: install.php');
    exit;
}
$GLOBALS['SP_CONFIG'] = require $spConfigFile;

date_default_timezone_set((string)cfg('timezone', 'America/Bogota'));
mb_internal_encoding('UTF-8');

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/MailParser.php';
require_once __DIR__ . '/Mailer.php';
require_once __DIR__ . '/Imap.php';
require_once __DIR__ . '/TicketService.php';

if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
    session_name('sp_soporte');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function cfg(string $key, $default = null)
{
    $c = $GLOBALS['SP_CONFIG'] ?? [];
    foreach (explode('.', $key) as $part) {
        if (!is_array($c) || !array_key_exists($part, $c)) {
            return $default;
        }
        $c = $c[$part];
    }
    return $c;
}
