// ============================================================
//  calculadora.js — Calculadora pública de tapitas (landing).
//  Con la cantidad de tapitas calcula cuántas piezas de cada tipo
//  se pueden fabricar, los gramos de plástico y el CO₂ evitado.
//  Usa los mismos pesos del sistema (vienen en data-conf).
// ============================================================
(function () {
    var caja = document.querySelector('.calc[data-conf]');
    if (!caja) return;
    var C;
    try { C = JSON.parse(caja.getAttribute('data-conf')); } catch (e) { return; }
    var inp = document.getElementById('calcTapitas');
    var rango = document.getElementById('calcRango');
    var resumen = document.getElementById('calcResumen');
    var fmt0 = new Intl.NumberFormat('es-AR', { maximumFractionDigits: 0 });
    var fmt2 = new Intl.NumberFormat('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function calcular() {
        var t = Math.max(0, Math.min(100000, Math.floor(Number(inp.value) || 0)));
        var gramos = t * C.tapita;
        C.piezas.forEach(function (p) {
            var porPieza = Math.ceil(p.gramos / C.tapita);   // tapitas enteras por pieza
            var n = porPieza > 0 ? Math.floor(t / porPieza) : 0;
            var el = caja.querySelector('.calc-pieza[data-tipo="' + p.tipo + '"] .calc-cant');
            if (el) el.textContent = fmt0.format(n);
            el && el.parentNode.classList.toggle('calc-cero', n === 0);
        });
        var kg = gramos / 1000;
        var co2 = gramos * C.co2g;
        resumen.innerHTML = '';
        var a = document.createElement('span');
        a.textContent = 'Son ' + (kg >= 1 ? fmt2.format(kg) + ' kg' : fmt0.format(gramos) + ' g') + ' de plástico';
        var b = document.createElement('strong');
        b.textContent = fmt2.format(co2) + ' kg de CO₂';
        resumen.appendChild(a);
        resumen.appendChild(document.createTextNode(' y evitás '));
        resumen.appendChild(b);
        resumen.appendChild(document.createTextNode(' frente a fabricarlo con plástico nuevo.'));
    }

    function poner(v, desde) {
        v = Math.max(0, Math.min(100000, Math.floor(Number(v) || 0)));
        if (desde !== 'inp') inp.value = v;
        if (desde !== 'rango') rango.value = Math.min(Number(rango.max), Math.max(Number(rango.min), v));
        calcular();
    }

    inp.addEventListener('input', function () { poner(inp.value, 'inp'); });
    rango.addEventListener('input', function () { poner(rango.value, 'rango'); });
    caja.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-v],[data-paso]');
        if (!b) return;
        if (b.hasAttribute('data-v')) poner(b.getAttribute('data-v'));
        else poner((Number(inp.value) || 0) + Number(b.getAttribute('data-paso')));
    });
    calcular();
})();
