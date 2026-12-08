<?php
/**
 * Tarea programada: lee el buzón IMAP y cierra tickets inactivos.
 *   Consola (recomendado):  php /ruta/soporte/cron.php
 *   Web (alternativa):      https://.../soporte/cron.php?token=TOKEN
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    $token = (string)($_GET['token'] ?? '');
    if ($token === '' || !hash_equals((string)setting('cron_token'), $token)) {
        http_response_code(403);
        exit('Acceso denegado');
    }
    header('Content-Type: text/plain; charset=utf-8');
}
@set_time_limit(240);

$r = SpTickets::fetchMailbox(100);
$cerrados = SpTickets::autoClose();

$linea = sprintf('[%s] nuevos=%d respuestas=%d ignorados=%d cerrados_por_inactividad=%d',
    date('Y-m-d H:i:s'), $r['nuevos'], $r['respuestas'], $r['ignorados'], $cerrados);
if ($r['errores']) {
    $linea .= ' errores=' . implode(' ; ', $r['errores']);
}
echo $linea . "\n";
