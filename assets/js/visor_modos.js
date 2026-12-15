// ============================================================
//  visor_modos.js — Alterna el visor de diseños entre 2D (SVG) y
//  3D (pieza extruida con three.js, se puede girar y acercar).
//  Usa window.TP3D de preview3d.js (módulo, puede cargar después).
// ============================================================
(function () {
  var b2 = document.getElementById('visorBtn2D');
  var b3 = document.getElementById('visorBtn3D');
  var v2 = document.getElementById('visor2d');
  var v3 = document.getElementById('visor3d');
  var hint = document.getElementById('visor3dHint');
  var ctrl = document.getElementById('visor3dCtrl');
  var giro = document.getElementById('visorGiro');
  var reset = document.getElementById('visorReset');
  if (!b2 || !b3 || !v2 || !v3) return;

  var girando = true, modo = '2d';
  function svgTexto() {
    var svg = v2.querySelector('svg');
    return svg ? new XMLSerializer().serializeToString(svg) : '';
  }
  function dims() {
    return {
      ancho: parseFloat(v3.getAttribute('data-ancho')) || 0,
      largo: parseFloat(v3.getAttribute('data-largo')) || 0,
      espesor: parseFloat(v3.getAttribute('data-espesor')) || 0
    };
  }
  function listo() { return !!(window.TP3D && window.TP3D.render); }
  function pintar3D() {
    if (!listo()) return false;
    window.TP3D.render(svgTexto(), v3, dims());
    if (window.TP3D.setGiro) window.TP3D.setGiro(girando);
    return true;
  }
  // Espera a que cargue el módulo 3D (sin depender de un evento).
  var esperando = null;
  function esperarYPintar() {
    if (esperando) return;
    var intentos = 0;
    esperando = setInterval(function () {
      intentos++;
      if (modo !== '3d') { clearInterval(esperando); esperando = null; return; }
      if (pintar3D() || intentos > 50) {
        clearInterval(esperando); esperando = null;
        if (intentos > 50 && !listo()) v3.innerHTML = '<p class="visor-3d-cargando">No se pudo cargar la vista 3D. Recargá la página.</p>';
      }
    }, 200);
  }
  function ver(m) {
    modo = m;
    var es3 = m === '3d';
    b2.classList.toggle('activo', !es3); b2.setAttribute('aria-pressed', String(!es3));
    b3.classList.toggle('activo', es3);  b3.setAttribute('aria-pressed', String(es3));
    v2.hidden = es3; v3.hidden = !es3; hint.hidden = !es3; ctrl.hidden = !es3;
    if (es3) {
      if (!pintar3D()) {
        v3.innerHTML = '<p class="visor-3d-cargando">Cargando vista 3D…</p>';
        esperarYPintar();
      }
    } else if (window.TP3D) {
      window.TP3D.limpiar();
    }
  }
  b2.addEventListener('click', function () { if (modo !== '2d') ver('2d'); });
  b3.addEventListener('click', function () { if (modo !== '3d') ver('3d'); });
  giro.addEventListener('click', function () {
    girando = !girando;
    if (window.TP3D && window.TP3D.setGiro) window.TP3D.setGiro(girando);
    giro.textContent = girando ? '⏸ Pausar giro' : '▶ Girar';
    giro.setAttribute('aria-pressed', String(girando));
  });
  reset.addEventListener('click', function () { if (window.TP3D && window.TP3D.reset) window.TP3D.reset(); });
})();
