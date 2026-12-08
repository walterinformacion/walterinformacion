<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require_login();

$at = q('SELECT * FROM sp_attachments WHERE id = ?', [(int)($_GET['id'] ?? 0)])->fetch();
$path = $at ? realpath(SP_ROOT . '/adjuntos/' . $at['ruta']) : false;
if (!$at || !$path || strpos($path, realpath(SP_ROOT . '/adjuntos')) !== 0 || !is_file($path)) {
    http_response_code(404);
    exit('Archivo no encontrado.');
}
$inline = preg_match('#^(image/(png|jpe?g|gif|webp)|application/pdf)$#', $at['mime']);
header('Content-Type: ' . ($inline ? $at['mime'] : 'application/octet-stream'));
header('X-Content-Type-Options: nosniff');
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($at['nombre']));
readfile($path);
