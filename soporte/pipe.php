#!/usr/local/bin/php -q
<?php
/**
 * Recepción instantánea por "Canalizar a un programa" (cPanel → Reenviadores).
 * cPanel entrega el correo crudo por la entrada estándar.
 * IMPORTANTE: este script no debe imprimir nada; cualquier salida genera un rebote.
 * Requiere permisos 755.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
ob_start();
try {
    require __DIR__ . '/includes/bootstrap.php';
    $raw = stream_get_contents(STDIN);
    if ($raw !== false && trim($raw) !== '') {
        SpTickets::processRawEmail($raw);
    }
} catch (Throwable $e) {
    @file_put_contents(__DIR__ . '/adjuntos/pipe-error.log', '[' . date('c') . '] ' . $e->getMessage() . "\n", FILE_APPEND);
}
ob_end_clean();
exit(0);
