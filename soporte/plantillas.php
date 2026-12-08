<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$agent = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $accion = (string)($_POST['accion'] ?? '');
    if ($accion === 'guardar') {
        foreach ((array)($_POST['tpl'] ?? []) as $clave => $d) {
            q('UPDATE sp_templates SET asunto = ?, cuerpo = ?, activo = ? WHERE clave = ?', [
                mb_substr(trim((string)$d['asunto']), 0, 250), str_replace("\r\n", "\n", (string)$d['cuerpo']), empty($d['activo']) ? 0 : 1, (string)$clave,
            ]);
        }
        setting_set('autocierre_activo', empty($_POST['autocierre_activo']) ? '0' : '1');
        setting_set('autocierre_dias', (string)max(1, min(365, (int)($_POST['autocierre_dias'] ?? 3))));
        setting_set('reabrir_al_responder', empty($_POST['reabrir_al_responder']) ? '0' : '1');
        flash('ok', 'Respuestas automáticas guardadas.');
    } elseif ($accion === 'probar') {
        $clave = (string)($_POST['clave'] ?? '');
        $tpl = SpTickets::template($clave);
        if ($tpl) {
            $vars = SpTickets::vars([
                'id' => 123, 'asunto' => 'Problema con mi factura electrónica', 'cliente_nombre' => 'Cliente de prueba',
                'cliente_email' => $agent['email'], 'estado' => 'abierto',
            ], ['agente_nombre' => $agent['nombre'], 'mensaje' => 'Este es un mensaje de ejemplo escrito por el agente.']);
            try {
                (new SpMailer())->send($agent['email'], $agent['nombre'], '[PRUEBA] ' . SpTickets::render($tpl['asunto'], $vars), SpTickets::render($tpl['cuerpo'], $vars));
                flash('ok', 'Correo de prueba enviado a ' . $agent['email'] . '.');
            } catch (Throwable $e) {
                flash('error', 'No se pudo enviar la prueba: ' . $e->getMessage());
            }
        }
    }
    redirect('plantillas.php');
}

$tpls = q("SELECT * FROM sp_templates ORDER BY FIELD(clave,'ticket_abierto','respuesta_agente','ticket_cerrado_inactividad','ticket_cerrado_manual'), clave")->fetchAll();
$variables = [
    '{numero}' => 'Número del ticket (000123)', '{asunto}' => 'Asunto de la solicitud', '{cliente_nombre}' => 'Nombre del cliente',
    '{cliente_email}' => 'Correo del cliente', '{estado}' => 'Estado actual', '{empresa}' => 'Nombre de la empresa',
    '{dias}' => 'Días para cierre automático', '{fecha}' => 'Fecha y hora actual', '{agente_nombre}' => 'Agente que responde',
    '{mensaje}' => 'Texto del agente (sólo en “Formato de respuesta”)',
];

page_header('Respuestas automáticas', 'plantillas.php');
?>
<h1>Respuestas automáticas</h1>
<form method="post" class="form">
  <?= csrf_field() ?><input type="hidden" name="accion" value="guardar">

  <section class="card">
    <h2>Reglas</h2>
    <label class="check"><input type="checkbox" name="autocierre_activo" value="1" <?= setting('autocierre_activo', '1') === '1' ? 'checked' : '' ?>>
      Cerrar automáticamente los tickets en <strong>“Esperando cliente”</strong> cuando el cliente no responde en
      <input type="number" name="autocierre_dias" min="1" max="365" value="<?= e(setting('autocierre_dias', '3')) ?>" class="input-xs"> días
      (y enviarle la plantilla “Cierre por inactividad”).</label>
    <label class="check"><input type="checkbox" name="reabrir_al_responder" value="1" <?= setting('reabrir_al_responder', '1') === '1' ? 'checked' : '' ?>>
      Si el cliente responde a un ticket cerrado, reabrirlo.</label>
  </section>

  <div class="tpl-layout">
    <div>
      <?php foreach ($tpls as $t): ?>
      <section class="card tpl">
        <div class="tpl-head">
          <h2><?= e($t['nombre']) ?></h2>
          <label class="switch"><input type="checkbox" name="tpl[<?= e($t['clave']) ?>][activo]" value="1" <?= $t['activo'] ? 'checked' : '' ?>> Activa</label>
        </div>
        <p class="muted small"><?= e($t['descripcion']) ?></p>
        <label>Asunto del correo<input name="tpl[<?= e($t['clave']) ?>][asunto]" value="<?= e($t['asunto']) ?>"></label>
        <label>Mensaje<textarea name="tpl[<?= e($t['clave']) ?>][cuerpo]" rows="9"><?= e($t['cuerpo']) ?></textarea></label>
        <button class="btn btn-sm" form="probar-<?= e($t['clave']) ?>">Enviarme una prueba</button>
        <?php if ($t['clave'] !== 'respuesta_agente'): ?>
          <span class="muted small">Al asunto se le añade siempre “[Ticket #000123]” para que las respuestas del cliente lleguen al mismo ticket.</span>
        <?php endif; ?>
      </section>
      <?php endforeach; ?>
      <button class="btn btn-primary btn-lg">Guardar cambios</button>
    </div>
    <aside class="card sticky">
      <h3>Variables disponibles</h3>
      <ul class="vars">
        <?php foreach ($variables as $k => $d): ?><li><code><?= e($k) ?></code> <span><?= e($d) ?></span></li><?php endforeach; ?>
      </ul>
      <p class="muted small">Guarde antes de enviar una prueba. La prueba se envía a su propio correo con datos de ejemplo.</p>
    </aside>
  </div>
</form>
<?php foreach ($tpls as $t): ?>
<form method="post" id="probar-<?= e($t['clave']) ?>" hidden><?= csrf_field() ?><input type="hidden" name="accion" value="probar"><input type="hidden" name="clave" value="<?= e($t['clave']) ?>"></form>
<?php endforeach; ?>
<?php page_footer();
