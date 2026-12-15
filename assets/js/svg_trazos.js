// ============================================================
//  svg_trazos.js — Hace VISIBLES los trazos muy finos de un SVG.
//  Los archivos para corte/mecanizado suelen venir como contornos
//  "hairline" (p. ej. rojo, 0.1 de grosor) dibujados en milímetros.
//  Al achicar el dibujo para que entre en pantalla, esos trazos
//  quedan de menos de 1 píxel y casi no se ven (puntitos rosados).
//  Acá medimos cada trazo YA en pantalla y, si es más fino que
//  `minPx`, lo engrosamos solo para la visualización (el archivo
//  guardado no cambia).
// ============================================================
(function () {
  function engrosar(svg, minPx) {
    if (!svg || !svg.querySelectorAll) return;
    minPx = minPx || 1.4;
    var els = svg.querySelectorAll('path,line,polyline,polygon,rect,circle,ellipse');
    for (var i = 0; i < els.length; i++) {
      var el = els[i];
      var cs = window.getComputedStyle(el);
      if (!cs.stroke || cs.stroke === 'none') continue;
      var m = el.getScreenCTM && el.getScreenCTM();
      if (!m) continue;
      var escala = Math.sqrt(Math.abs(m.a * m.d - m.b * m.c)) || 1;
      var sw = parseFloat(cs.strokeWidth);
      if (isNaN(sw)) sw = 1;
      if (sw * escala < minPx) el.style.strokeWidth = (minPx / escala) + 'px';
    }
  }

  // Convierte texto SVG en un nodo <svg> limpio para mostrar en la página
  // (sin scripts, sin foreignObject, sin manejadores on* ni enlaces javascript:).
  // Devuelve null si el texto no es un SVG válido.
  function nodoSeguro(texto) {
    var doc;
    try { doc = new DOMParser().parseFromString(texto, 'image/svg+xml'); } catch (e) { return null; }
    if (!doc || doc.getElementsByTagName('parsererror').length) return null;
    var raiz = doc.documentElement;
    if (!raiz || raiz.nodeName.toLowerCase() !== 'svg') return null;
    var malos = raiz.querySelectorAll('script, foreignObject');
    for (var i = 0; i < malos.length; i++) malos[i].parentNode.removeChild(malos[i]);
    var todos = raiz.querySelectorAll('*');
    var lista = [raiz];
    for (var j = 0; j < todos.length; j++) lista.push(todos[j]);
    lista.forEach(function (el) {
      for (var k = el.attributes.length - 1; k >= 0; k--) {
        var a = el.attributes[k], n = a.name.toLowerCase(), v = (a.value || '').trim().toLowerCase();
        if (n.indexOf('on') === 0 || (n.indexOf('href') !== -1 && v.indexOf('javascript:') === 0)) el.removeAttribute(a.name);
      }
    });
    return document.importNode(raiz, true);
  }

  window.TPTrazos = { engrosar: engrosar, nodoSeguro: nodoSeguro };

  // Visor de diseños: aplicar sobre el SVG incrustado al cargar y al cambiar el tamaño.
  function aplicarVisor() {
    var svgs = document.querySelectorAll('.svg-visor svg');
    for (var i = 0; i < svgs.length; i++) engrosar(svgs[i], 1.4);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', aplicarVisor);
  else aplicarVisor();
  var t;
  window.addEventListener('resize', function () { clearTimeout(t); t = setTimeout(aplicarVisor, 150); });
})();
