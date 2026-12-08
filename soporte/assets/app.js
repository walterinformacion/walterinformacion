(function () {
  'use strict';
  var csrf = (document.querySelector('meta[name="csrf"]') || {}).content || '';

  function post(data) {
    var body = new FormData();
    Object.keys(data).forEach(function (k) { body.append(k, data[k]); });
    body.append('csrf', csrf);
    return fetch('api.php', { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (r) { return r.json(); });
  }

  /* ---------- Kanban: arrastrar y soltar ---------- */
  var board = document.getElementById('kanban');
  if (board) {
    var dragged = null;
    var moved = false;

    board.addEventListener('dragstart', function (e) {
      var card = e.target.closest('.card-ticket');
      if (!card) return;
      dragged = card;
      moved = false;
      card.classList.add('dragging');
      e.dataTransfer.effectAllowed = 'move';
      e.dataTransfer.setData('text/plain', card.dataset.id);
    });
    board.addEventListener('dragend', function () {
      if (dragged) dragged.classList.remove('dragging');
      board.querySelectorAll('.drag-over').forEach(function (c) { c.classList.remove('drag-over'); });
    });
    board.querySelectorAll('.column').forEach(function (col) {
      col.addEventListener('dragover', function (e) { e.preventDefault(); col.classList.add('drag-over'); });
      col.addEventListener('dragleave', function (e) { if (!col.contains(e.relatedTarget)) col.classList.remove('drag-over'); });
      col.addEventListener('drop', function (e) {
        e.preventDefault();
        col.classList.remove('drag-over');
        if (!dragged) return;
        var from = dragged.closest('.column');
        if (from === col) return;
        var estado = col.dataset.estado;
        if (estado === 'cerrado' && !confirm('¿Cerrar el ticket #' + dragged.querySelector('.ct-num').textContent.replace('#', '') +
            '?\nSe enviará al cliente el correo de cierre si la plantilla está activa.')) return;
        var card = dragged;
        var body = col.querySelector('.column-body');
        var empty = body.querySelector('.empty');
        if (empty) empty.remove();
        body.prepend(card);
        moved = true;
        updateCounts();
        post({ accion: 'mover', id: card.dataset.id, estado: estado }).then(function (r) {
          if (!r.ok) {
            alert(r.error || 'No se pudo mover el ticket');
            from.querySelector('.column-body').prepend(card);
            updateCounts();
          }
        }).catch(function () {
          alert('Error de red. Se recargará el tablero.');
          location.reload();
        });
      });
    });
    // Evita abrir el ticket justo después de soltarlo.
    board.addEventListener('click', function (e) {
      if (moved && e.target.closest('.card-ticket')) { e.preventDefault(); moved = false; }
    }, true);

    function updateCounts() {
      board.querySelectorAll('.column').forEach(function (col) {
        col.querySelector('.count').textContent = col.querySelectorAll('.card-ticket').length;
      });
    }
  }

  /* ---------- Revisar correo ---------- */
  var btn = document.getElementById('btn-revisar');
  if (btn) {
    var run = function (silent) {
      btn.disabled = true;
      btn.textContent = 'Revisando…';
      post({ accion: 'revisar_correo' }).then(function (r) {
        btn.disabled = false;
        btn.textContent = 'Revisar correo';
        if (!r.ok) { if (!silent) alert(r.error); return; }
        var cambios = r.nuevos + r.respuestas + r.cerrados;
        if (r.errores && r.errores.length && !silent) alert('Avisos:\n' + r.errores.join('\n'));
        if (cambios > 0) { location.reload(); return; }
        var info = document.getElementById('ultima-revision');
        if (info) info.textContent = 'Última revisión del correo: hace un momento';
        if (!silent) alert('No hay correos nuevos.');
      }).catch(function () {
        btn.disabled = false;
        btn.textContent = 'Revisar correo';
      });
    };
    btn.addEventListener('click', function () { run(false); });
    if (btn.dataset.auto === '1') run(true);
  }

  /* ---------- Caja de respuesta del ticket ---------- */
  var reply = document.getElementById('reply-box');
  if (reply) {
    var send = document.getElementById('btn-enviar');
    var ta = reply.querySelector('textarea');
    var onlyReply = reply.querySelector('.only-reply');
    var phReply = ta.placeholder;
    reply.querySelectorAll('input[name="accion"]').forEach(function (r) {
      r.addEventListener('change', function () {
        var note = r.value === 'nota' && r.checked;
        reply.classList.toggle('is-note', note);
        send.textContent = note ? 'Guardar nota interna' : 'Enviar respuesta';
        onlyReply.style.display = note ? 'none' : '';
        ta.placeholder = note ? 'Nota visible sólo para el equipo de soporte.' : phReply;
      });
    });
    reply.addEventListener('submit', function () {
      send.disabled = true;
      send.textContent = 'Enviando…';
    });
    ta.addEventListener('keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') reply.requestSubmit();
    });
  }

  var selEstado = document.getElementById('sel-estado');
  if (selEstado) {
    var notif = document.getElementById('notif-cierre');
    var inicial = selEstado.value;
    selEstado.addEventListener('change', function () {
      notif.hidden = !(selEstado.value === 'cerrado' && inicial !== 'cerrado');
    });
  }
})();
