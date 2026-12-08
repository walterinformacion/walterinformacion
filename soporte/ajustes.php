<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$agent = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $accion = (string)($_POST['accion'] ?? '');
    try {
        if ($accion === 'correo') {
            foreach (['empresa_nombre', 'from_name', 'from_email', 'reply_to_email', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user',
                      'imap_host', 'imap_port', 'imap_secure', 'imap_user', 'imap_folder', 'revision_web_minutos'] as $k) {
                setting_set($k, trim((string)($_POST[$k] ?? '')));
            }
            foreach (['smtp_pass', 'imap_pass'] as $k) {
                if (($_POST[$k] ?? '') !== '') { // vacío = conservar la actual
                    setting_set($k, secret_encrypt((string)$_POST[$k]));
                }
            }
            setting_set('nuevo_a_abierto_al_ver', empty($_POST['nuevo_a_abierto_al_ver']) ? '0' : '1');
            flash('ok', 'Configuración guardada.');
        } elseif ($accion === 'probar_smtp') {
            $m = new SpMailer();
            try {
                $m->send($agent['email'], $agent['nombre'], 'Prueba de envío · Módulo de soporte', "Si recibe este correo, el envío (SMTP) está bien configurado.\n\n" . date('d/m/Y H:i'));
                flash('ok', 'Correo de prueba enviado a ' . $agent['email'] . '. Revise su bandeja (y la carpeta de spam).');
            } catch (Throwable $e) {
                flash('error', 'Falló el envío: ' . $e->getMessage() . ($m->lastLog() ? ' | ' . str_replace("\n", ' | ', $m->lastLog()) : ''));
            }
        } elseif ($accion === 'probar_imap') {
            $imap = new SpImap();
            $imap->connect((string)setting('imap_host'), (int)setting('imap_port', '993'), (string)setting('imap_secure', 'ssl'));
            $imap->login((string)setting('imap_user'), setting_secret('imap_pass'));
            $total = $imap->select((string)setting('imap_folder', 'INBOX'));
            $noLeidos = count($imap->searchUnseen());
            $imap->logout();
            flash('ok', "Conexión IMAP correcta. La carpeta tiene $total correos, $noLeidos sin leer (se convertirán en tickets).");
        } elseif ($accion === 'agente_nuevo') {
            $email = strtolower(trim((string)$_POST['email']));
            $pass = (string)$_POST['password'];
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || trim((string)$_POST['nombre']) === '' || strlen($pass) < 8) {
                throw new RuntimeException('Nombre, correo válido y contraseña de mínimo 8 caracteres son obligatorios.');
            }
            q('INSERT INTO sp_agents (nombre, email, password_hash, rol, activo, creado_en) VALUES (?, ?, ?, ?, 1, ?)',
                [trim((string)$_POST['nombre']), $email, password_hash($pass, PASSWORD_DEFAULT), ($_POST['rol'] ?? '') === 'admin' ? 'admin' : 'agente', now()]);
            flash('ok', 'Agente creado.');
        } elseif ($accion === 'agente_estado') {
            $id = (int)$_POST['id'];
            if ($id === (int)$agent['id']) {
                throw new RuntimeException('No puede desactivarse a sí mismo.');
            }
            q('UPDATE sp_agents SET activo = 1 - activo WHERE id = ?', [$id]);
            flash('ok', 'Agente actualizado.');
        } elseif ($accion === 'agente_clave') {
            $pass = (string)$_POST['password'];
            if (strlen($pass) < 8) {
                throw new RuntimeException('La contraseña debe tener al menos 8 caracteres.');
            }
            q('UPDATE sp_agents SET password_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), (int)$_POST['id']]);
            flash('ok', 'Contraseña actualizada.');
        } elseif ($accion === 'nuevo_token') {
            setting_set('cron_token', bin2hex(random_bytes(16)));
            flash('ok', 'Se generó un nuevo token para el cron.');
        }
    } catch (PDOException $e) {
        flash('error', strpos($e->getMessage(), 'Duplicate') !== false ? 'Ya existe un agente con ese correo.' : 'Error de base de datos: ' . $e->getMessage());
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
    }
    redirect('ajustes.php');
}

$s = function (string $k, string $d = '') {
    return e(setting($k, $d));
};
$agentes = q('SELECT * FROM sp_agents ORDER BY activo DESC, nombre')->fetchAll();
$phpBin = PHP_BINDIR . '/php';
$cronUrl = rtrim((string)cfg('base_url', ''), '/') . '/cron.php?token=' . setting('cron_token');

page_header('Configuración', 'ajustes.php');
?>
<h1>Configuración</h1>

<form method="post" class="form">
  <?= csrf_field() ?><input type="hidden" name="accion" value="correo">
  <div class="grid2">
    <section class="card">
      <h2>General</h2>
      <label>Nombre de la empresa<input name="empresa_nombre" value="<?= $s('empresa_nombre') ?>"></label>
      <label>Nombre del remitente<input name="from_name" value="<?= $s('from_name') ?>" placeholder="Soporte The Experts"></label>
      <label>Correo de soporte (remitente)<input type="email" name="from_email" value="<?= $s('from_email') ?>" placeholder="soporte@theexperts.com.co"></label>
      <label>Responder a (opcional)<input type="email" name="reply_to_email" value="<?= $s('reply_to_email') ?>" placeholder="Dejar vacío para usar el mismo"></label>
      <label>Revisar el correo al abrir el tablero cada<input type="number" min="1" name="revision_web_minutos" value="<?= $s('revision_web_minutos', '5') ?>" class="input-xs"> minutos</label>
      <label class="check"><input type="checkbox" name="nuevo_a_abierto_al_ver" value="1" <?= setting('nuevo_a_abierto_al_ver', '0') === '1' ? 'checked' : '' ?>> Pasar de “Nuevo” a “Abierto” cuando un agente abre el ticket</label>
    </section>

    <section class="card">
      <h2>Recepción (IMAP)</h2>
      <p class="muted small">Buzón del que se leen las solicitudes. En cPanel: <em>Cuentas de correo → Connect Devices</em> muestra estos datos.</p>
      <label>Servidor entrante<input name="imap_host" value="<?= $s('imap_host') ?>" placeholder="mail.theexperts.com.co"></label>
      <div class="grid2">
        <label>Puerto<input name="imap_port" value="<?= $s('imap_port', '993') ?>"></label>
        <label>Seguridad<select name="imap_secure"><?php foreach (['ssl' => 'SSL (993)', 'tls' => 'STARTTLS (143)', 'none' => 'Ninguna'] as $k => $l): ?><option value="<?= $k ?>" <?= setting('imap_secure', 'ssl') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
      </div>
      <label>Usuario<input name="imap_user" value="<?= $s('imap_user') ?>" placeholder="soporte@theexperts.com.co" autocomplete="off"></label>
      <label>Contraseña<input type="password" name="imap_pass" placeholder="<?= setting('imap_pass') ? '•••••••• (guardada; dejar vacío para conservar)' : '' ?>" autocomplete="new-password"></label>
      <label>Carpeta<input name="imap_folder" value="<?= $s('imap_folder', 'INBOX') ?>"></label>
    </section>

    <section class="card">
      <h2>Envío (SMTP)</h2>
      <p class="muted small">Si deja el servidor vacío se usará el correo interno del hosting (mail()). Se recomienda SMTP para evitar spam.</p>
      <label>Servidor saliente<input name="smtp_host" value="<?= $s('smtp_host') ?>" placeholder="mail.theexperts.com.co"></label>
      <div class="grid2">
        <label>Puerto<input name="smtp_port" value="<?= $s('smtp_port', '465') ?>"></label>
        <label>Seguridad<select name="smtp_secure"><?php foreach (['ssl' => 'SSL (465)', 'tls' => 'STARTTLS (587)', 'none' => 'Ninguna (25)'] as $k => $l): ?><option value="<?= $k ?>" <?= setting('smtp_secure', 'ssl') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
      </div>
      <label>Usuario<input name="smtp_user" value="<?= $s('smtp_user') ?>" autocomplete="off"></label>
      <label>Contraseña<input type="password" name="smtp_pass" placeholder="<?= setting('smtp_pass') ? '•••••••• (guardada; dejar vacío para conservar)' : '' ?>" autocomplete="new-password"></label>
    </section>

    <section class="card">
      <h2>Automatización (cron)</h2>
      <p class="small">Para que el correo se revise y los tickets se cierren por inactividad aunque nadie abra el tablero, cree en cPanel → <em>Trabajos de cron</em> una tarea cada 5 minutos con:</p>
      <pre class="code"><?= e($phpBin) ?> <?= e(SP_ROOT) ?>/cron.php</pre>
      <p class="small">Alternativa si su plan no permite PHP por consola:</p>
      <pre class="code">wget -q -O /dev/null "<?= e($cronUrl) ?>"</pre>
      <p class="small">Última revisión: <strong><?= e(setting('ultima_revision') ? fecha((string)setting('ultima_revision')) : 'nunca') ?></strong></p>
      <p class="small muted">Opcional (recepción instantánea): cPanel → <em>Reenviadores → Agregar reenviador → Avanzado → Canalizar a un programa</em>: <code><?= e(preg_replace('#^/home\d*/[^/]+/#', '', SP_ROOT)) ?>/pipe.php</code> (permisos 755)</p>
    </section>
  </div>
  <button class="btn btn-primary btn-lg">Guardar configuración</button>
</form>

<div class="actions-row">
  <form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="probar_smtp"><button class="btn">Probar envío (SMTP)</button></form>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="probar_imap"><button class="btn">Probar recepción (IMAP)</button></form>
  <form method="post" onsubmit="return confirm('¿Generar un token nuevo? Deberá actualizar el cron con wget.')"><?= csrf_field() ?><input type="hidden" name="accion" value="nuevo_token"><button class="btn btn-link">Regenerar token del cron</button></form>
</div>

<section class="card">
  <h2>Agentes</h2>
  <table class="table">
    <thead><tr><th>Nombre</th><th>Correo</th><th>Rol</th><th>Estado</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($agentes as $a): ?>
      <tr class="<?= $a['activo'] ? '' : 'inactive' ?>">
        <td><?= e($a['nombre']) ?></td><td><?= e($a['email']) ?></td><td><?= $a['rol'] === 'admin' ? 'Administrador' : 'Agente' ?></td>
        <td><?= $a['activo'] ? 'Activo' : 'Inactivo' ?></td>
        <td class="row-actions">
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="accion" value="agente_clave"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
            <input type="password" name="password" placeholder="Nueva contraseña" minlength="8" required class="input-sm"><button class="btn btn-sm">Cambiar</button></form>
          <?php if ((int)$a['id'] !== (int)$agent['id']): ?>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="accion" value="agente_estado"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
            <button class="btn btn-sm"><?= $a['activo'] ? 'Desactivar' : 'Activar' ?></button></form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <form method="post" class="form inline-form">
    <?= csrf_field() ?><input type="hidden" name="accion" value="agente_nuevo">
    <input name="nombre" placeholder="Nombre" required>
    <input type="email" name="email" placeholder="Correo" required>
    <input type="password" name="password" placeholder="Contraseña (mín. 8)" minlength="8" required>
    <select name="rol"><option value="agente">Agente</option><option value="admin">Administrador</option></select>
    <button class="btn btn-primary">Agregar agente</button>
  </form>
</section>
<?php page_footer();
