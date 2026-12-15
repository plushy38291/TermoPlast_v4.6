// ============================================================
//  avisos.js — Campanita de avisos del emprendedor.
//  Abre / cierra la lista y, al abrirla, marca los avisos como
//  leídos en el servidor (api/avisos.php, con token CSRF).
// ============================================================
(function () {
    var caja = document.querySelector('.avisos');
    if (!caja) return;
    var btn = caja.querySelector('.avisos-btn');
    var panel = caja.querySelector('.avisos-panel');
    var badge = caja.querySelector('.avisos-badge');
    var marcado = false;
    // La barra lateral tiene un filtro CSS que "encierra" a los elementos fijos
    // y los recortaría: por eso la lista vive en <body> y se ubica junto a la campanita.
    document.body.appendChild(panel);

    function ubicar() {
        var r = btn.getBoundingClientRect();
        var W = window.innerWidth, H = window.innerHeight;
        panel.style.left = panel.style.right = panel.style.top = panel.style.bottom = '';
        if (btn.closest('.sidebar-nav') && W >= 993) {
            panel.style.left = (r.right + 12) + 'px';
            panel.style.bottom = Math.max(10, H - r.bottom) + 'px';
        } else if (W <= 560) {
            panel.style.left = '10px'; panel.style.right = '10px';
            panel.style.top = (r.bottom + 10) + 'px';
            panel.style.width = 'auto';
        } else {
            panel.style.top = (r.bottom + 8) + 'px';
            panel.style.right = Math.max(10, W - r.right) + 'px';
        }
    }
    window.addEventListener('resize', function () { if (!panel.hidden) ubicar(); });

    function cerrar() {
        panel.hidden = true;
        btn.setAttribute('aria-expanded', 'false');
    }
    function abrir() {
        ubicar();
        panel.hidden = false;
        btn.setAttribute('aria-expanded', 'true');
        if (!marcado && badge) {
            marcado = true;
            var datos = new FormData();
            datos.append('csrf', caja.getAttribute('data-csrf') || '');
            fetch(caja.getAttribute('data-api'), { method: 'POST', body: datos, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    if (j && j.ok) {
                        badge.remove();
                        btn.setAttribute('aria-label', 'Avisos (sin avisos nuevos)');
                        // Los resaltados se apagan al cerrar, así se ve cuáles eran nuevos.
                        panel.classList.add('avisos-leidos');
                    }
                })
                .catch(function () { marcado = false; });
        }
    }
    btn.addEventListener('click', function (e) {
        e.stopPropagation();
        if (panel.hidden) abrir(); else cerrar();
    });
    document.addEventListener('click', function (e) {
        if (!panel.hidden && !caja.contains(e.target) && !panel.contains(e.target)) cerrar();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !panel.hidden) { cerrar(); btn.focus(); }
    });
})();
