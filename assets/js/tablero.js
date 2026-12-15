// ============================================================
//  tablero.js — Arrastrar y soltar del tablero de producción.
//  En compu: drag & drop. En celular: flechas ◀ ▶ de cada tarjeta.
//  Cada movimiento se guarda en el servidor (admin/tablero.php);
//  si falla, la tarjeta vuelve a su columna.
// ============================================================
(function () {
    var tablero = document.getElementById('kanban');
    if (!tablero) return;
    var csrf = tablero.getAttribute('data-csrf') || '';
    var aviso = document.getElementById('kbAviso');
    var columnas = Array.prototype.slice.call(tablero.querySelectorAll('.kb-col'));
    var orden = columnas.map(function (c) { return c.getAttribute('data-estado'); });
    var arrastrada = null;
    var timerAviso = null;

    function mostrar(msg, ok) {
        aviso.textContent = msg;
        aviso.className = 'kb-aviso ' + (ok ? 'ok' : 'mal');
        aviso.hidden = false;
        clearTimeout(timerAviso);
        timerAviso = setTimeout(function () { aviso.hidden = true; }, 3500);
    }

    function refrescar() {
        columnas.forEach(function (col, i) {
            var cards = col.querySelectorAll('.kb-card');
            col.querySelector('.kb-cuenta').textContent = cards.length;
            col.querySelector('.kb-vacio').hidden = cards.length > 0;
            Array.prototype.forEach.call(cards, function (c) {
                c.setAttribute('data-estado', orden[i]);
                var atras = c.querySelector('[data-dir="-1"]'), adelante = c.querySelector('[data-dir="1"]');
                if (atras) atras.disabled = (i === 0);
                if (adelante) adelante.disabled = (i === orden.length - 1);
                // El botón "Marcar entregado" solo tiene sentido en Finalizado.
                var ent = c.querySelector('.kb-entrega');
                if (orden[i] === 'finalizado' && !ent) {
                    ent = document.createElement('div'); ent.className = 'kb-entrega';
                    ent.innerHTML = '<button type="button" class="btn kb-entregar">📦 Marcar entregado</button>';
                    c.insertBefore(ent, c.querySelector('.kb-mover'));
                } else if (orden[i] !== 'finalizado' && ent) { ent.remove(); }
            });
        });
    }

    function lista(estado) {
        return tablero.querySelector('.kb-col[data-estado="' + estado + '"] .kb-lista');
    }

    function mover(card, estado) {
        var desde = card.getAttribute('data-estado');
        if (!estado || estado === desde) return;
        var origen = card.parentNode, siguiente = card.nextSibling;
        var destino = lista(estado);
        destino.insertBefore(card, estado === 'finalizado' ? destino.firstChild : destino.querySelector('.kb-vacio'));
        card.classList.add('kb-guardando');
        refrescar();

        var datos = new FormData();
        datos.append('accion', 'mover');
        datos.append('csrf', csrf);
        datos.append('pedido_id', card.getAttribute('data-id'));
        datos.append('estado', estado);
        fetch(window.location.pathname, { method: 'POST', body: datos, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                card.classList.remove('kb-guardando');
                if (!j.ok) throw new Error(j.msg || 'No se pudo guardar');
                card.classList.add('kb-ok');
                setTimeout(function () { card.classList.remove('kb-ok'); }, 900);
                mostrar(j.msg + ' Se le avisó al emprendedor.', true);
            })
            .catch(function (e) {
                card.classList.remove('kb-guardando');
                origen.insertBefore(card, siguiente);
                refrescar();
                mostrar(e.message || 'No se pudo guardar el cambio.', false);
            });
    }

    // ---- Drag & drop ----
    tablero.addEventListener('dragstart', function (e) {
        var c = e.target.closest && e.target.closest('.kb-card');
        if (!c || c.classList.contains('kb-entregado')) return;
        arrastrada = c;
        c.classList.add('kb-arrastrando');
        e.dataTransfer.effectAllowed = 'move';
        try { e.dataTransfer.setData('text/plain', c.getAttribute('data-id')); } catch (err) {}
    });
    tablero.addEventListener('dragend', function () {
        if (arrastrada) arrastrada.classList.remove('kb-arrastrando');
        arrastrada = null;
        columnas.forEach(function (c) { c.classList.remove('kb-sobre'); });
    });
    columnas.forEach(function (col) {
        col.addEventListener('dragover', function (e) {
            if (!arrastrada) return;
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            col.classList.add('kb-sobre');
        });
        col.addEventListener('dragleave', function (e) {
            if (!col.contains(e.relatedTarget)) col.classList.remove('kb-sobre');
        });
        col.addEventListener('drop', function (e) {
            e.preventDefault();
            col.classList.remove('kb-sobre');
            if (arrastrada) mover(arrastrada, col.getAttribute('data-estado'));
        });
    });

    // ---- Registrar la entrega ----
    tablero.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('.kb-entregar');
        if (!b) return;
        var card = b.closest('.kb-card');
        b.disabled = true;
        var datos = new FormData();
        datos.append('accion', 'entregar');
        datos.append('csrf', csrf);
        datos.append('pedido_id', card.getAttribute('data-id'));
        fetch(window.location.pathname, { method: 'POST', body: datos, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j.ok) throw new Error(j.msg || 'No se pudo registrar la entrega');
                var hoy = new Date();
                b.parentNode.innerHTML = '<span class="badge badge-entregado">✓ Entregado ' +
                    String(hoy.getDate()).padStart(2, '0') + '/' + String(hoy.getMonth() + 1).padStart(2, '0') + '</span>';
                card.classList.add('kb-entregado');
                card.setAttribute('draggable', 'false');
                var mv = card.querySelector('.kb-mover'); if (mv) mv.remove();
                lista('finalizado').appendChild(card);
                lista('finalizado').appendChild(lista('finalizado').querySelector('.kb-vacio'));
                mostrar(j.msg + ' Se le avisó al emprendedor.', true);
            })
            .catch(function (err) { b.disabled = false; mostrar(err.message, false); });
    });

    // ---- Flechas (celular y teclado) ----
    tablero.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('.kb-btn');
        if (!b) return;
        var card = b.closest('.kb-card');
        var i = orden.indexOf(card.getAttribute('data-estado')) + parseInt(b.getAttribute('data-dir'), 10);
        if (i >= 0 && i < orden.length) mover(card, orden[i]);
    });
})();
