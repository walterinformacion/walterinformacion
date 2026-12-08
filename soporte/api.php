<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$agent = current_agent();
if (!$agent) {
    json_out(['ok' => false, 'error' => 'Sesión expirada. Vuelva a iniciar sesión.'], 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['ok' => false, 'error' => 'Método no permitido'], 405);
}
csrf_check();

$accion = (string)($_POST['accion'] ?? '');
try {
    switch ($accion) {
        case 'mover':
            $id = (int)($_POST['id'] ?? 0);
            $estado = (string)($_POST['estado'] ?? '');
            SpTickets::changeStatus($id, $estado, $agent, true);
            json_out(['ok' => true]);
            break;

        case 'revisar_correo':
            $r = SpTickets::fetchMailbox();
            $r['cerrados'] = SpTickets::autoClose();
            json_out(['ok' => true] + $r);
            break;

        default:
            json_out(['ok' => false, 'error' => 'Acción desconocida'], 400);
    }
} catch (Throwable $e) {
    json_out(['ok' => false, 'error' => $e->getMessage()], 400);
}
