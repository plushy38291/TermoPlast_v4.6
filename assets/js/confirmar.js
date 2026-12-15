// ============================================================
//  confirmar.js — Pide confirmación antes de enviar formularios
//  marcados con data-confirmar="pregunta". Reemplaza los
//  onsubmit="return confirm(...)" en línea, que la CSP bloquea.
// ============================================================
document.addEventListener('submit', function (e) {
  var f = e.target;
  var q = f && f.getAttribute && f.getAttribute('data-confirmar');
  if (q && !window.confirm(q)) e.preventDefault();
}, true);
