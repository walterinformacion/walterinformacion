<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$agent = require_login();

$id = (int)($_GET['id'] ?? 0);
try {
    $t = SpTickets::get($id);
} catch (Throwable $e) {
    flash('error', 'El ticket no existe.');
    redirect('index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $accion = (string)($_POST['accion'] ?? '');
    $files = SpTickets::normalizeFiles($_FILES['adjuntos'] ?? null);
    $texto = trim((string)($_POST['mensaje'] ?? ''));

    if ($accion === 'responder') {
        if ($texto === '') {
            flash('error', 'Escriba un mensaje antes de enviar.');
        } else {
            $r = SpTickets::reply($id, $agent, $texto, (string)($_POST['estado_despues'] ?? 'esperando_cliente'), $files);
            $r['ok'] ? flash('ok', 'Respuesta enviada al cliente por correo.')
                     : flash('error', 'La respuesta quedó guardada pero NO se pudo enviar el correo: ' . $r['error']);
        }
    } elseif ($accion === 'nota') {
        if ($texto !== '') {
            SpTickets::addNote($id, $agent, $texto, $files);
            flash('ok', 'Nota interna agregada (el cliente no la ve).');
        }
    } elseif ($accion === 'propiedades') {
        $prio = (string)($_POST['prioridad'] ?? $t['prioridad']);
        $agenteId = ($_POST['agente_id'] ?? '') === '' ? null : (int)$_POST['agente_id'];
        if (isset(prioridades()[$prio])) {
            q('UPDATE sp_tickets SET prioridad = ?, agente_id = ?, actualizado_en = ? WHERE id = ?', [$prio, $agenteId, now(), $id]);
        }
        $nuevoEstado = (string)($_POST['estado'] ?? $t['estado']);
        if ($nuevoEstado !== $t['estado']) {
            SpTickets::changeStatus($id, $nuevoEstado, $agent, !empty($_POST['notificar_cierre']));
        }
        flash('ok', 'Ticket actualizado.');
    } elseif ($accion === 'reenviar') {
        // Reintenta el envío de una respuesta que falló.
        $mid = (int)($_POST['mensaje_id'] ?? 0);
        $m = q('SELECT * FROM sp_messages WHERE id = ? AND ticket_id = ? AND tipo = "agente" AND enviado = 0', [$mid, $id])->fetch();
        if ($m) {
            q('DELETE FROM sp_messages WHERE id = ?', [$mid]);
            $r = SpTickets::reply($id, $agent, $m['cuerpo'], $t['estado'] === 'cerrado' ? 'cerrado' : 'esperando_cliente');
            $r['ok'] ? flash('ok', 'Respuesta reenviada.') : flash('error', 'Sigue sin poder enviarse: ' . $r['error']);
        }
    }
    redirect('ticket.php?id=' . $id);
}

if (!$t['leido']) {
    q('UPDATE sp_tickets SET leido = 1 WHERE id = ?', [$id]);
}
if ($t['estado'] === 'nuevo' && setting('nuevo_a_abierto_al_ver', '0') === '1') {
    SpTickets::changeStatus($id, 'abierto', $agent, false);
    $t = SpTickets::get($id);
}

$mensajes = q('SELECT m.*, a.nombre AS agente_nombre FROM sp_messages m LEFT JOIN sp_agents a ON a.id = m.agente_id WHERE m.ticket_id = ? ORDER BY m.id', [$id])->fetchAll();
$adjuntos = [];
foreach (q('SELECT * FROM sp_attachments WHERE ticket_id = ?', [$id])->fetchAll() as $at) {
    $adjuntos[$at['message_id']][] = $at;
}
$otros = q('SELECT id, asunto, estado, creado_en FROM sp_tickets WHERE cliente_email = ? AND id <> ? ORDER BY id DESC LIMIT 10', [$t['cliente_email'], $id])->fetchAll();

page_header('Ticket #' . ticket_numero($id));
?>
<div class="ticket-layout">
  <div class="ticket-main">
    <div class="ticket-title">
      <a href="index.php" class="muted small">← Volver al tablero</a>
      <h1><span class="muted">#<?= ticket_numero($id) ?></span> <?= e($t['asunto']) ?></h1>
      <span class="badge estado-<?= e($t['estado']) ?>"><?= e(estados()[$t['estado']]) ?></span>
      <span class="badge prio-badge-<?= e($t['prioridad']) ?>"><?= e(prioridades()[$t['prioridad']]) ?></span>
    </div>

    <div class="thread">
      <?php foreach ($mensajes as $m): ?>
        <?php if ($m['tipo'] === 'sistema'): ?>
          <div class="msg msg-sistema">
            <details>
              <summary><?= e(strtok($m['cuerpo'], "\n")) ?> · <span class="muted"><?= e(fecha($m['creado_en'])) ?></span>
                <?php if ($m['error_envio']): ?><span class="badge badge-error">No enviado</span><?php endif; ?></summary>
              <div class="msg-body"><?= nl2br(e($m['cuerpo'])) ?></div>
              <?php if ($m['error_envio']): ?><p class="error-text">Error: <?= e($m['error_envio']) ?></p><?php endif; ?>
            </details>
          </div>
        <?php else: ?>
          <article class="msg msg-<?= e($m['tipo']) ?>">
            <header>
              <strong><?php
                if ($m['tipo'] === 'cliente') {
                    echo e($m['de_nombre'] ?: $m['de_email']);
                    if ($m['de_nombre']) echo ' <span class="muted">&lt;' . e($m['de_email']) . '&gt;</span>';
                } else {
                    echo e($m['agente_nombre'] ?: $m['de_nombre'] ?: 'Agente');
                }
              ?></strong>
              <span class="tag"><?= ['cliente' => 'Cliente', 'agente' => 'Respuesta', 'nota' => 'Nota interna'][$m['tipo']] ?? '' ?></span>
              <span class="muted small"><?= e(fecha($m['creado_en'])) ?></span>
              <?php if ($m['tipo'] === 'agente'): ?>
                <?php if ($m['enviado']): ?><span class="badge badge-ok">Enviado por correo</span>
                <?php else: ?>
                  <span class="badge badge-error" title="<?= e($m['error_envio']) ?>">No enviado</span>
                  <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="accion" value="reenviar"><input type="hidden" name="mensaje_id" value="<?= (int)$m['id'] ?>"><button class="btn btn-sm">Reintentar</button></form>
                <?php endif; ?>
              <?php endif; ?>
            </header>
            <div class="msg-body"><?= nl2br(e($m['cuerpo'])) ?></div>
            <?php if (!empty($adjuntos[$m['id']])): ?>
              <ul class="attachments">
                <?php foreach ($adjuntos[$m['id']] as $at): ?>
                  <li><a href="descargar.php?id=<?= (int)$at['id'] ?>">📎 <?= e($at['nombre']) ?></a> <span class="muted small"><?= round($at['tamano'] / 1024) ?> KB</span></li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>
            <?php if ($m['cuerpo_original'] && trim($m['cuerpo_original']) !== trim($m['cuerpo'])): ?>
              <details class="original"><summary>Ver correo completo</summary><pre><?= e($m['cuerpo_original']) ?></pre></details>
            <?php endif; ?>
          </article>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>

    <form method="post" enctype="multipart/form-data" class="reply-box" id="reply-box">
      <?= csrf_field() ?>
      <div class="tabs">
        <label class="tab"><input type="radio" name="accion" value="responder" checked> Responder al cliente</label>
        <label class="tab"><input type="radio" name="accion" value="nota"> Nota interna</label>
      </div>
      <textarea name="mensaje" rows="7" placeholder="Escriba su respuesta. Se enviará a <?= e($t['cliente_email']) ?> con el formato de la plantilla “Formato de respuesta del agente”."></textarea>
      <div class="reply-actions">
        <input type="file" name="adjuntos[]" multiple>
        <label class="only-reply">Después de enviar, pasar a
          <select name="estado_despues">
            <?php foreach (estados() as $k => $l): if ($k === 'nuevo') continue; ?>
              <option value="<?= $k ?>" <?= $k === 'esperando_cliente' ? 'selected' : '' ?>><?= e($l) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <button class="btn btn-primary" id="btn-enviar">Enviar respuesta</button>
      </div>
    </form>
  </div>

  <aside class="ticket-side">
    <form method="post" class="card form">
      <?= csrf_field() ?><input type="hidden" name="accion" value="propiedades">
      <h3>Propiedades</h3>
      <label>Estado
        <select name="estado" id="sel-estado">
          <?php foreach (estados() as $k => $l): ?><option value="<?= $k ?>" <?= $t['estado'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label class="check" id="notif-cierre" hidden><input type="checkbox" name="notificar_cierre" value="1" checked> Enviar correo de cierre al cliente</label>
      <label>Prioridad
        <select name="prioridad">
          <?php foreach (prioridades() as $k => $l): ?><option value="<?= $k ?>" <?= $t['prioridad'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
        </select>
      </label>
      <label>Asignado a
        <select name="agente_id">
          <option value="">— Sin asignar —</option>
          <?php foreach (agents_activos() as $a): ?><option value="<?= (int)$a['id'] ?>" <?= (int)$t['agente_id'] === (int)$a['id'] ? 'selected' : '' ?>><?= e($a['nombre']) ?></option><?php endforeach; ?>
        </select>
      </label>
      <button class="btn">Guardar cambios</button>
    </form>

    <div class="card">
      <h3>Cliente</h3>
      <p><strong><?= e($t['cliente_nombre'] ?: '—') ?></strong><br><a href="mailto:<?= e($t['cliente_email']) ?>"><?= e($t['cliente_email']) ?></a></p>
      <dl class="dl">
        <dt>Creado</dt><dd><?= e(fecha($t['creado_en'])) ?></dd>
        <dt>Últ. mensaje cliente</dt><dd><?= e(fecha($t['ultimo_msg_cliente_en'])) ?></dd>
        <dt>Últ. respuesta agente</dt><dd><?= e(fecha($t['ultimo_msg_agente_en'])) ?></dd>
        <?php if ($t['cerrado_en']): ?><dt>Cerrado</dt><dd><?= e(fecha($t['cerrado_en'])) ?></dd><?php endif; ?>
        <dt>Canal</dt><dd><?= e($t['canal'] === 'email' ? 'Correo' : 'Manual') ?></dd>
      </dl>
      <?php if ($t['estado'] === 'esperando_cliente' && setting('autocierre_activo', '1') === '1' && $t['ultimo_msg_agente_en']): ?>
        <p class="muted small">Se cerrará automáticamente el <?= e(fecha(date('Y-m-d H:i:s', strtotime($t['ultimo_msg_agente_en']) + (int)setting('autocierre_dias', '3') * 86400))) ?> si el cliente no responde.</p>
      <?php endif; ?>
    </div>

    <?php if ($otros): ?>
    <div class="card">
      <h3>Otros tickets del cliente</h3>
      <ul class="plain">
        <?php foreach ($otros as $o): ?>
          <li><a href="ticket.php?id=<?= (int)$o['id'] ?>">#<?= ticket_numero((int)$o['id']) ?> <?= e($o['asunto']) ?></a> <span class="badge estado-<?= e($o['estado']) ?>"><?= e(estados()[$o['estado']]) ?></span></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>
  </aside>
</div>
<?php page_footer();
