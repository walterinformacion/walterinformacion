<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$agent = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = strtolower(trim((string)($_POST['cliente_email'] ?? '')));
    $nombre = trim((string)($_POST['cliente_nombre'] ?? ''));
    $asunto = trim((string)($_POST['asunto'] ?? ''));
    $mensaje = trim((string)($_POST['mensaje'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $asunto === '' || $mensaje === '') {
        flash('error', 'Complete el correo del cliente, el asunto y la descripción.');
    } else {
        $id = SpTickets::create($email, $nombre, $asunto, $mensaje, [
            'canal'        => 'manual',
            'prioridad'    => isset(prioridades()[$_POST['prioridad'] ?? '']) ? $_POST['prioridad'] : 'normal',
            'agente_id'    => ($_POST['agente_id'] ?? '') === '' ? null : (int)$_POST['agente_id'],
            'enviar_acuse' => !empty($_POST['enviar_acuse']),
            'creado_por'   => $agent['id'],
        ]);
        flash('ok', 'Ticket #' . ticket_numero($id) . ' creado.');
        redirect('ticket.php?id=' . $id);
    }
}

page_header('Nuevo ticket', 'nuevo.php');
?>
<form method="post" class="card form medium">
  <?= csrf_field() ?>
  <h1>Nuevo ticket</h1>
  <p class="muted">Para solicitudes recibidas por teléfono, WhatsApp u otro medio. Las solicitudes por correo se crean solas.</p>
  <div class="grid2">
    <label>Correo del cliente<input type="email" name="cliente_email" required value="<?= e($_POST['cliente_email'] ?? '') ?>"></label>
    <label>Nombre del cliente<input name="cliente_nombre" value="<?= e($_POST['cliente_nombre'] ?? '') ?>"></label>
  </div>
  <label>Asunto<input name="asunto" required value="<?= e($_POST['asunto'] ?? '') ?>"></label>
  <label>Descripción de la solicitud<textarea name="mensaje" rows="7" required><?= e($_POST['mensaje'] ?? '') ?></textarea></label>
  <div class="grid2">
    <label>Prioridad
      <select name="prioridad"><?php foreach (prioridades() as $k => $l): ?><option value="<?= $k ?>" <?= $k === 'normal' ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
    </label>
    <label>Asignar a
      <select name="agente_id"><option value="">— Sin asignar —</option>
        <?php foreach (agents_activos() as $a): ?><option value="<?= (int)$a['id'] ?>" <?= (int)$a['id'] === (int)$agent['id'] ? 'selected' : '' ?>><?= e($a['nombre']) ?></option><?php endforeach; ?>
      </select>
    </label>
  </div>
  <label class="check"><input type="checkbox" name="enviar_acuse" value="1" checked> Enviar al cliente el correo automático “Ticket abierto” con su número</label>
  <button class="btn btn-primary">Crear ticket</button>
</form>
<?php page_footer();
