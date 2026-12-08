<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$agent = require_login();

$buscar = trim((string)($_GET['q'] ?? ''));
$filtroAgente = (string)($_GET['agente'] ?? '');
$filtroPrioridad = (string)($_GET['prioridad'] ?? '');

$where = [];
$params = [];
if ($buscar !== '') {
    $where[] = '(t.asunto LIKE ? OR t.cliente_email LIKE ? OR t.cliente_nombre LIKE ? OR t.id = ?)';
    $like = '%' . $buscar . '%';
    array_push($params, $like, $like, $like, (int)ltrim(preg_replace('/\D/', '', $buscar), '0'));
}
if ($filtroAgente === 'mios') {
    $where[] = 't.agente_id = ?';
    $params[] = $agent['id'];
} elseif ($filtroAgente === 'sin') {
    $where[] = 't.agente_id IS NULL';
} elseif (ctype_digit($filtroAgente)) {
    $where[] = 't.agente_id = ?';
    $params[] = (int)$filtroAgente;
}
if (isset(prioridades()[$filtroPrioridad])) {
    $where[] = 't.prioridad = ?';
    $params[] = $filtroPrioridad;
}
// Los cerrados sólo se muestran 30 días en el tablero (búsqueda los muestra todos).
if ($buscar === '') {
    $where[] = "(t.estado <> 'cerrado' OR t.cerrado_en >= ?)";
    $params[] = date('Y-m-d H:i:s', time() - 30 * 86400);
}
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$tickets = q("SELECT t.*, a.nombre AS agente_nombre,
                (SELECT COUNT(*) FROM sp_messages m WHERE m.ticket_id = t.id AND m.tipo IN ('cliente','agente')) AS num_mensajes
              FROM sp_tickets t LEFT JOIN sp_agents a ON a.id = t.agente_id
              $sqlWhere
              ORDER BY FIELD(t.prioridad,'urgente','alta','normal','baja'), t.actualizado_en DESC
              LIMIT 500", $params)->fetchAll();

$columnas = array_fill_keys(array_keys(estados()), []);
foreach ($tickets as $t) {
    $columnas[$t['estado']][] = $t;
}

$imapOk = trim((string)setting('imap_host', '')) !== '';
$ultima = (string)setting('ultima_revision', '');
$minutos = max(1, (int)setting('revision_web_minutos', '5'));
$revisarAhora = $imapOk && (!$ultima || time() - strtotime($ultima) > $minutos * 60);

page_header('Tablero', 'index.php');
?>
<div class="toolbar">
  <form class="filters" method="get">
    <input type="search" name="q" placeholder="Buscar por asunto, cliente o #número" value="<?= e($buscar) ?>">
    <select name="agente">
      <option value="">Todos los agentes</option>
      <option value="mios" <?= $filtroAgente === 'mios' ? 'selected' : '' ?>>Asignados a mí</option>
      <option value="sin" <?= $filtroAgente === 'sin' ? 'selected' : '' ?>>Sin asignar</option>
      <?php foreach (agents_activos() as $a): ?>
        <option value="<?= (int)$a['id'] ?>" <?= $filtroAgente === (string)$a['id'] ? 'selected' : '' ?>><?= e($a['nombre']) ?></option>
      <?php endforeach; ?>
    </select>
    <select name="prioridad">
      <option value="">Toda prioridad</option>
      <?php foreach (prioridades() as $k => $l): ?>
        <option value="<?= $k ?>" <?= $filtroPrioridad === $k ? 'selected' : '' ?>><?= e($l) ?></option>
      <?php endforeach; ?>
    </select>
    <button class="btn">Filtrar</button>
    <?php if ($buscar || $filtroAgente || $filtroPrioridad): ?><a class="btn btn-link" href="index.php">Limpiar</a><?php endif; ?>
  </form>
  <div class="toolbar-right">
    <?php if ($imapOk): ?>
      <span class="muted small" id="ultima-revision">Última revisión del correo: <?= e($ultima ? hace($ultima) : 'nunca') ?></span>
      <button class="btn" id="btn-revisar" data-auto="<?= $revisarAhora ? '1' : '0' ?>">Revisar correo</button>
    <?php else: ?>
      <a class="btn btn-warn" href="ajustes.php">Configurar el buzón de correo</a>
    <?php endif; ?>
    <a class="btn btn-primary" href="nuevo.php">+ Nuevo ticket</a>
  </div>
</div>

<div class="kanban" id="kanban">
  <?php foreach (estados() as $clave => $nombre): ?>
  <section class="column" data-estado="<?= $clave ?>">
    <header class="column-head estado-<?= $clave ?>">
      <span><?= e($nombre) ?></span>
      <span class="count"><?= count($columnas[$clave]) ?></span>
    </header>
    <div class="column-body">
      <?php foreach ($columnas[$clave] as $t): ?>
      <a class="card-ticket prio-<?= e($t['prioridad']) ?> <?= !$t['leido'] ? 'unread' : '' ?>" href="ticket.php?id=<?= (int)$t['id'] ?>" draggable="true" data-id="<?= (int)$t['id'] ?>">
        <div class="ct-top">
          <span class="ct-num">#<?= ticket_numero((int)$t['id']) ?></span>
          <span class="badge prio-badge-<?= e($t['prioridad']) ?>"><?= e(prioridades()[$t['prioridad']] ?? $t['prioridad']) ?></span>
        </div>
        <div class="ct-subject"><?= e($t['asunto']) ?></div>
        <div class="ct-client"><?= e($t['cliente_nombre'] ?: $t['cliente_email']) ?></div>
        <div class="ct-meta">
          <span title="Última actividad <?= e(fecha($t['actualizado_en'])) ?>"><?= e(hace($t['actualizado_en'])) ?></span>
          <span>💬 <?= (int)$t['num_mensajes'] ?></span>
          <span class="ct-agent"><?= $t['agente_nombre'] ? e($t['agente_nombre']) : '<em>Sin asignar</em>' ?></span>
        </div>
      </a>
      <?php endforeach; ?>
      <?php if (!$columnas[$clave]): ?><p class="empty">Sin tickets</p><?php endif; ?>
    </div>
  </section>
  <?php endforeach; ?>
</div>
<p class="muted small">Arrastre las tarjetas entre columnas para cambiar el estado. Al soltar en <strong>Cerrado</strong> se envía al cliente la plantilla “Cierre del ticket por un agente” (si está activa).</p>
<?php page_footer();
