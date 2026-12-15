// ============================================================
//  simulador.js — Prensa de moldeo por compresión (simulación).
//  Lee la configuración del atributo data-config (#simulador),
//  anima el SVG de la máquina y muestra la pieza resultante.
//  No hace pedidos al servidor ni guarda datos.
// ============================================================
(function () {
  var raiz = document.getElementById('simulador');
  if (!raiz) return;
  var CFG;
  try { CFG = JSON.parse(raiz.getAttribute('data-config')); } catch (e) { return; }

  var NS = 'http://www.w3.org/2000/svg';
  var LENTO = !(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  var $ = function (id) { return document.getElementById(id); };

  var COLORES = [
    { n: 'Rojo', c: '#e5484d' }, { n: 'Azul', c: '#3e63dd' }, { n: 'Verde', c: '#30a46c' },
    { n: 'Amarillo', c: '#f5c518' }, { n: 'Naranja', c: '#f76b15' }, { n: 'Blanco', c: '#f1f3f2' },
    { n: 'Negro', c: '#2b2f2e' }
  ];
  var ETAPAS = ['Carga registrada', 'Calentamiento', 'Prensado', 'Enfriado', 'Desmolde y pieza lista'];

  var est = { pieza: 0, mat: 0, color: 0, carga: [], corriendo: false, minutos: 0 };

  // ---------- utilidades ----------
  function el(tag, attrs, padre) {
    var e = document.createElementNS(NS, tag);
    for (var k in attrs) e.setAttribute(k, attrs[k]);
    if (padre) padre.appendChild(e);
    return e;
  }
  function anim(ms, fn) {
    ms = LENTO ? ms : ms * 0.2;
    return new Promise(function (ok) {
      var t0 = null;
      function paso(t) {
        if (t0 === null) t0 = t;
        var p = Math.min(1, (t - t0) / ms);
        fn(p < 0.5 ? 2 * p * p : 1 - Math.pow(-2 * p + 2, 2) / 2, p);
        if (p < 1) requestAnimationFrame(paso); else ok();
      }
      requestAnimationFrame(paso);
    });
  }
  function esperar(ms) { return new Promise(function (ok) { setTimeout(ok, LENTO ? ms : ms * 0.2); }); }
  function fmtNum(n, d) { return Number(n).toLocaleString('es-AR', { minimumFractionDigits: d || 0, maximumFractionDigits: d || 0 }); }
  function pieza() { return CFG.piezas[est.pieza]; }
  function mat() { return CFG.materiales[est.mat] || { nombre: 'HDPE', co2: 0.0027, temp: 180 }; }

  // ---------- botones de opciones ----------
  function opciones(cont, lista, etiqueta, sub, clave) {
    cont.innerHTML = '';
    lista.forEach(function (it, i) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'sim-op' + (est[clave] === i ? ' activo' : '');
      b.setAttribute('aria-pressed', est[clave] === i ? 'true' : 'false');
      b.innerHTML = '<strong></strong><small></small>';
      b.querySelector('strong').textContent = etiqueta(it);
      b.querySelector('small').textContent = sub(it);
      b.addEventListener('click', function () {
        if (est.corriendo || est[clave] === i) return;
        est[clave] = i;
        vaciar();
        render();
      });
      cont.appendChild(b);
    });
  }
  function colores() {
    var cont = $('simColores');
    cont.innerHTML = '';
    COLORES.forEach(function (c, i) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'sim-color' + (est.color === i ? ' activo' : '');
      b.style.background = c.c;
      b.title = c.n;
      b.setAttribute('aria-label', 'Tapitas color ' + c.n);
      b.setAttribute('aria-pressed', est.color === i ? 'true' : 'false');
      b.addEventListener('click', function () { est.color = i; colores(); textoIngresar(); });
      cont.appendChild(b);
    });
  }
  function textoIngresar() {
    var n = Math.min(10, Math.max(1, pieza().tapitas - est.carga.length));
    $('simIngresar').textContent = '+ Ingresar ' + n + (n === 1 ? ' tapita (' : ' tapitas (') + COLORES[est.color].n.toLowerCase() + ')';
  }

  // ---------- carga en el molde ----------
  var SLOTS = [];
  (function () { for (var f = 0; f < 3; f++) for (var c = 0; c < 23; c++) SLOTS.push({ x: 144 + c * 7 + (f % 2) * 3.5, y: 270 - f * 6.5 }); })();

  function dibujarCarga() {
    var g = $('simCarga');
    g.innerHTML = '';
    var total = pieza().tapitas || 1;
    var n = Math.min(SLOTS.length, Math.round(est.carga.length / total * SLOTS.length));
    for (var i = 0; i < n; i++) {
      var col = est.carga[Math.floor(i / n * est.carga.length)];
      el('circle', { cx: SLOTS[i].x, cy: SLOTS[i].y, r: 3.4, fill: col, stroke: 'rgba(0,0,0,.25)', 'stroke-width': '.6' }, g);
    }
  }
  function actualizarCuenta() {
    var p = pieza(), n = est.carga.length;
    var gramos = Math.min(p.gramos, n * CFG.pesoTapita);
    var dg = p.gramos < 10 ? 2 : 0;   // piezas chicas (moneda): con decimales
    $('simCuenta').textContent = fmtNum(n) + ' de ' + fmtNum(p.tapitas) + (p.tapitas === 1 ? ' tapita · ' : ' tapitas · ') + fmtNum(gramos, dg) + ' de ' + fmtNum(p.gramos, dg) + ' g';
    $('simBarra').style.width = Math.min(100, n / p.tapitas * 100) + '%';
    $('simLecCarga').textContent = fmtNum(gramos, dg) + ' g';
    var lleno = n >= p.tapitas;
    $('simIniciar').disabled = !lleno || est.corriendo;
    $('simIngresar').disabled = lleno || est.corriendo;
    $('simLlenar').disabled = lleno || est.corriendo;
    $('simVaciar').disabled = n === 0 || est.corriendo;
    if (!est.corriendo) estado(lleno ? 'Carga completa' : (n ? 'Cargando' : 'En espera'));
    textoIngresar();
  }
  function caer(cant, color) {
    var g = $('simCaida');
    var visibles = Math.min(cant, 6);
    for (var i = 0; i < visibles; i++) {
      (function (k) {
        var x = 150 + Math.random() * 140;
        var c = el('circle', { cx: x, cy: 90, r: 5, fill: color, stroke: 'rgba(0,0,0,.3)', 'stroke-width': '1' }, g);
        setTimeout(function () {
          anim(520, function (e) { c.setAttribute('cy', 90 + e * 168); }).then(function () { c.remove(); });
        }, k * 70);
      })(i);
    }
  }
  function ingresar(cant) {
    var p = pieza();
    var falta = p.tapitas - est.carga.length;
    cant = Math.min(cant, falta);
    if (cant <= 0) return;
    var color = COLORES[est.color].c;
    for (var i = 0; i < cant; i++) est.carga.push(color);
    caer(cant, color);
    setTimeout(dibujarCarga, LENTO ? 450 : 90);
    actualizarCuenta();
  }
  function vaciar() {
    est.carga = [];
    $('simCarga').innerHTML = '';
    $('simCarga').removeAttribute('transform');
    $('simBlur').setAttribute('stdDeviation', '0');
    actualizarCuenta();
  }

  // ---------- indicadores ----------
  function estado(txt, cls) {
    var s = $('simEstado');
    s.textContent = txt;
    s.className = 'sim-estado' + (cls ? ' ' + cls : '');
  }
  function temperatura(t) {
    t = Math.round(t);
    $('simTempTxt').textContent = t + '°';
    $('simLecTemp').textContent = t + ' °C';
    var h = Math.max(0, Math.min(1, (t - 20) / 200)) * 190;
    var nivel = $('simTermoNivel');
    nivel.setAttribute('height', h);
    nivel.setAttribute('y', 317 - h);
    var calor = Math.max(0, Math.min(1, (t - 40) / 150));
    raiz.style.setProperty('--sim-calor', calor.toFixed(3));
    $('simBrillo').setAttribute('opacity', (calor * 0.9).toFixed(3));
  }
  function reloj(min) {
    est.minutos = min;
    var m = Math.floor(min), s = Math.round((min - m) * 60);
    if (s === 60) { m++; s = 0; }
    $('simLecTiempo').textContent = m + ':' + (s < 10 ? '0' : '') + s + ' min';
  }
  function led(id, on) { $(id).classList.toggle('on', !!on); }
  function etapas(activa) {
    var ol = $('simEtapas');
    ol.innerHTML = '';
    ETAPAS.forEach(function (t, i) {
      var li = document.createElement('li');
      li.textContent = t;
      if (i < activa) li.className = 'hecha';
      else if (i === activa) li.className = 'activa';
      ol.appendChild(li);
    });
  }
  function platoSup(dy) { $('simPlatoSup').setAttribute('transform', 'translate(0 ' + dy + ')'); }

  // ---------- ciclo ----------
  function ciclo() {
    if (est.corriendo) return;
    est.corriendo = true;
    actualizarCuenta();
    var T = mat().temp;
    var carga = $('simCarga');
    // Minutos simulados de cada etapa (vienen del PHP; el calentamiento
    // se escala según la temperatura objetivo: 200 °C ≈ 3,5 min).
    var C = CFG.ciclo || { calentar_a_200: 3.5, prensado: 3, enfriado: 5 };
    var tCal = C.calentar_a_200 * (T - 25) / (200 - 25);
    var tBaja = 0.3, tPren = C.prensado, tFrio = C.enfriado;
    var t1 = tCal, t2 = t1 + tBaja, t3 = t2 + tPren, t4 = t3 + tFrio;
    etapas(0); estado('Carga registrada', 'act'); reloj(0);

    esperar(600).then(function () {
      etapas(1); estado('Calentando a ' + T + ' °C', 'cal'); led('ledCal', true);
      return anim(4200, function (e) {
        temperatura(25 + e * (T - 25)); reloj(e * t1);
        $('simBlur').setAttribute('stdDeviation', (e * 2.4).toFixed(2));
      });
    }).then(function () {
      etapas(2); estado('Prensando', 'pren'); led('ledPren', true);
      return anim(1500, function (e) { platoSup(e * 76); reloj(t1 + e * tBaja); });
    }).then(function () {
      $('simVapor').setAttribute('opacity', '1');
      return anim(2200, function (e) {
        $('simPresion').setAttribute('width', (e * 40).toFixed(1));
        carga.setAttribute('transform', 'translate(0 ' + (274 * e * 0.3).toFixed(2) + ') scale(1 ' + (1 - e * 0.3).toFixed(3) + ')');
        reloj(t2 + e * tPren);
      });
    }).then(function () {
      etapas(3); estado('Enfriando', 'frio'); led('ledCal', false); led('ledFrio', true);
      $('simVapor').setAttribute('opacity', '0');
      return anim(3200, function (e) { temperatura(T - e * (T - 45)); reloj(t3 + e * tFrio); });
    }).then(function () {
      etapas(4); estado('Desmoldando', 'act'); led('ledPren', false);
      return anim(1300, function (e) {
        platoSup(76 - e * 76);
        $('simPresion').setAttribute('width', ((1 - e) * 40).toFixed(1));
      });
    }).then(function () {
      led('ledFrio', false);
      etapas(5); estado('Pieza lista ✔', 'ok');
      return esperar(400);
    }).then(resultado);
  }

  // ---------- resultado ----------
  function marmol(svg, cols) {
    var defs = el('defs', {}, svg);
    var pat = el('pattern', { id: 'simMarmol', width: 160, height: 160, patternUnits: 'userSpaceOnUse' }, defs);
    el('rect', { width: 160, height: 160, fill: cols[0] }, pat);
    var semilla = 7;
    function rnd() { semilla = (semilla * 9301 + 49297) % 233280; return semilla / 233280; }
    for (var i = 0; i < 14; i++) {
      var y = rnd() * 170 - 5, a = 6 + rnd() * 14, w = 5 + rnd() * 12;
      var d = 'M-10 ' + y.toFixed(1);
      for (var x = -10; x <= 170; x += 30) d += ' Q' + (x + 15) + ' ' + (y + (rnd() > .5 ? a : -a)).toFixed(1) + ' ' + (x + 30) + ' ' + y.toFixed(1);
      el('path', { d: d, fill: 'none', stroke: cols[i % cols.length], 'stroke-width': w.toFixed(1), 'stroke-linecap': 'round', opacity: .9 }, pat);
    }
  }
  function dibujarPieza(svg, tipo, cols) {
    svg.innerHTML = '';
    marmol(svg, cols);
    function con(o) { o.fill = 'url(#simMarmol)'; o.stroke = 'rgba(0,0,0,.35)'; o['stroke-width'] = 2; return o; }
    if (tipo === 'llavero') {
      el('path', con({ d: 'M44 34 h72 a18 18 0 0 1 18 18 v56 a18 18 0 0 1 -18 18 h-72 a18 18 0 0 1 -18 -18 v-56 a18 18 0 0 1 18 -18 z M44 52 a8 8 0 1 0 16 0 a8 8 0 1 0 -16 0 z', 'fill-rule': 'evenodd' }), svg);
    } else if (tipo === 'moneda') {
      el('circle', con({ cx: 80, cy: 80, r: 56 }), svg);
      el('circle', { cx: 80, cy: 80, r: 44, fill: 'none', stroke: 'rgba(0,0,0,.3)', 'stroke-width': 3, 'stroke-dasharray': '4 5' }, svg);
      var t = el('text', { x: 80, y: 92, 'text-anchor': 'middle', 'font-size': 34, 'font-weight': 800, fill: 'rgba(0,0,0,.35)' }, svg);
      t.textContent = 'TP';
    } else if (tipo === 'portavasos') {
      el('circle', con({ cx: 80, cy: 80, r: 62 }), svg);
      el('circle', { cx: 80, cy: 80, r: 50, fill: 'none', stroke: 'rgba(0,0,0,.25)', 'stroke-width': 2 }, svg);
    } else {
      el('path', con({ d: 'M38 56 L122 56 L110 140 L50 140 Z' }), svg);
      el('rect', con({ x: 30, y: 40, width: 100, height: 20, rx: 4 }), svg);
    }
  }
  function resultado() {
    var p = pieza(), m = mat();
    var cuenta = {};
    est.carga.forEach(function (c) { cuenta[c] = (cuenta[c] || 0) + 1; });
    var cols = Object.keys(cuenta).sort(function (a, b) { return cuenta[b] - cuenta[a]; });
    var nombres = cols.map(function (c) {
      var x = COLORES.filter(function (k) { return k.c === c; })[0];
      return (x ? x.n : c) + ' ×' + cuenta[c];
    });
    var co2 = p.gramos * m.co2;
    var d = new Date();
    var lote = 'SIM-' + String(d.getFullYear()).slice(2) + ('0' + (d.getMonth() + 1)).slice(-2) + ('0' + d.getDate()).slice(-2) + '-' + Math.floor(1000 + Math.random() * 9000);

    $('simModalT').textContent = p.nombre + ' de ' + m.nombre + ' reciclado';
    $('simResLote').textContent = 'Lote simulado ' + lote;
    $('simResCo2').textContent = '−' + fmtNum(co2, 2) + ' kg CO₂';
    dibujarPieza($('simResPieza'), p.tipo, cols.length ? cols : ['#15b3a6']);
    var ul = $('simResDatos');
    ul.innerHTML = '';
    [['Tapitas usadas', fmtNum(est.carga.length)],
     ['Plástico', fmtNum(p.gramos, p.gramos < 10 ? 2 : 0) + ' g'],
     ['Material', m.nombre + ' a ' + m.temp + ' °C'],
     ['Tiempo de ciclo', '~' + fmtNum(est.minutos, 1) + ' min'],
     ['Colores', nombres.join(', ')]].forEach(function (r) {
      var li = document.createElement('li');
      li.innerHTML = '<span></span><strong></strong>';
      li.firstChild.textContent = r[0];
      li.lastChild.textContent = r[1];
      ul.appendChild(li);
    });
    var qr = $('simQr');
    qr.innerHTML = '';
    if (typeof qrcode !== 'undefined' && CFG.urlPedido) {
      try {
        var q = qrcode(0, 'M'); q.addData(CFG.urlPedido); q.make();
        qr.innerHTML = q.createImgTag(4, 8);
        var img = qr.querySelector('img');
        if (img) { img.alt = 'QR para hacer un pedido'; img.style.width = '120px'; img.style.height = '120px'; img.style.imageRendering = 'pixelated'; }
      } catch (e) { qr.textContent = ''; }
    }
    $('simModal').hidden = false;
    $('simOtra').focus();
  }
  function cerrar() {
    $('simModal').hidden = true;
    est.corriendo = false;
    vaciar();
    temperatura(25); reloj(0); etapas(-1);
    $('simIniciar').focus();
  }

  // ---------- inicio ----------
  function render() {
    opciones($('simPiezas'), CFG.piezas, function (p) { return p.nombre; }, function (p) { return fmtNum(p.gramos) + ' g · ' + fmtNum(p.tapitas) + (p.tapitas === 1 ? ' tapita' : ' tapitas'); }, 'pieza');
    opciones($('simMateriales'), CFG.materiales, function (m) { return m.nombre; }, function (m) { return '~' + m.temp + ' °C'; }, 'mat');
    actualizarCuenta();
  }
  $('simIngresar').addEventListener('click', function () { ingresar(10); });
  $('simLlenar').addEventListener('click', function () { ingresar(pieza().tapitas); });
  $('simVaciar').addEventListener('click', vaciar);
  $('simIniciar').addEventListener('click', ciclo);
  $('simOtra').addEventListener('click', cerrar);
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !$('simModal').hidden) cerrar(); });

  colores(); textoIngresar(); render(); temperatura(25); reloj(0); etapas(-1);
})();
