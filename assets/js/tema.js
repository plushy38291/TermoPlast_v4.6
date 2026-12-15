// ============================================================
//  tema.js — Alterna modo claro/oscuro y recuerda la elección.
//  Sin onclick en línea (compatible con la CSP por nonce).
// ============================================================
(function () {
  var KEY = "termoplast_tema";

  function leer() { try { return localStorage.getItem(KEY); } catch (e) { return null; } }
  function guardar(v) { try { localStorage.setItem(KEY, v); } catch (e) {} }

  function esOscuroEfectivo() {
    var t = document.documentElement.getAttribute("data-tema");
    if (t === "dark") return true;
    if (t === "light") return false;
    return window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches;
  }

  function aplicar(t) {
    if (t === "dark" || t === "light") document.documentElement.setAttribute("data-tema", t);
    else document.documentElement.removeAttribute("data-tema");
    pintarIconos();
  }

  function pintarIconos() {
    var ico = esOscuroEfectivo() ? "☀️" : "🌙";
    var els = document.querySelectorAll(".tema-toggle");
    for (var i = 0; i < els.length; i++) {
      els[i].textContent = ico;
      els[i].setAttribute("aria-label", esOscuroEfectivo() ? "Cambiar a modo claro" : "Cambiar a modo oscuro");
    }
  }

  // Aplicar la elección guardada cuanto antes (reduce el parpadeo).
  var g = leer();
  if (g) aplicar(g);

  document.addEventListener("DOMContentLoaded", function () {
    pintarIconos();
    var els = document.querySelectorAll(".tema-toggle");
    for (var i = 0; i < els.length; i++) {
      els[i].addEventListener("click", function () {
        var nuevo = esOscuroEfectivo() ? "light" : "dark";
        guardar(nuevo);
        aplicar(nuevo);
      });
    }
  });

  // --- Menú hamburguesa (navegación en móvil) ---
  document.addEventListener("DOMContentLoaded", function () {
    var btn = document.querySelector(".nav-toggle");
    if (!btn) return;
    var bar = btn.closest(".topbar");
    function cerrar() { bar.classList.remove("nav-open"); btn.setAttribute("aria-expanded", "false"); }
    btn.addEventListener("click", function (e) {
      e.stopPropagation();
      var abierto = bar.classList.toggle("nav-open");
      btn.setAttribute("aria-expanded", abierto ? "true" : "false");
    });
    // Cerrar al elegir una sección o al tocar fuera del menú.
    bar.querySelectorAll(".nav-item").forEach(function (a) { a.addEventListener("click", cerrar); });
    document.addEventListener("click", function (e) {
      if (bar.classList.contains("nav-open") && !bar.contains(e.target)) cerrar();
    });
  });


  // --- Ojito para ver/ocultar la contraseña en todos los campos de contraseña ---
  var OJO = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>';
  var OJO_TACHADO = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 19c-7 0-11-7-11-7a18.5 18.5 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 7 11 7a18.5 18.5 0 0 1-2.16 3.19"/><path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>';
  document.addEventListener("DOMContentLoaded", function () {
    document.querySelectorAll('input[type="password"]').forEach(function (inp) {
      if (inp.closest(".pw-wrap")) return;
      var wrap = document.createElement("span");
      wrap.className = "pw-wrap";
      inp.parentNode.insertBefore(wrap, inp);
      wrap.appendChild(inp);
      var b = document.createElement("button");
      b.type = "button";
      b.className = "pw-ojo";
      b.setAttribute("aria-label", "Mostrar contraseña");
      b.setAttribute("aria-pressed", "false");
      b.innerHTML = OJO;
      wrap.appendChild(b);
      b.addEventListener("click", function () {
        var ver = inp.type === "password";
        inp.type = ver ? "text" : "password";
        b.innerHTML = ver ? OJO_TACHADO : OJO;
        b.setAttribute("aria-label", ver ? "Ocultar contraseña" : "Mostrar contraseña");
        b.setAttribute("aria-pressed", ver ? "true" : "false");
        inp.focus();
      });
      // Al enviar, la volvemos a ocultar (que no quede visible si se vuelve atrás).
      if (inp.form) inp.form.addEventListener("submit", function () {
        inp.type = "password"; b.innerHTML = OJO; b.setAttribute("aria-pressed", "false");
      });
    });
  });

  // --- Los mensajes de ÉXITO se van solos a los 6 segundos (los de error quedan) ---
  document.addEventListener("DOMContentLoaded", function () {
    document.querySelectorAll(".alert-success").forEach(function (al) {
      if (al.closest("form") || al.querySelector("a, button")) return;   // si tiene un link, lo dejamos
      setTimeout(function () {
        al.classList.add("alert-saliendo");
        setTimeout(function () { if (al.parentNode) al.parentNode.removeChild(al); }, 450);
      }, 6000);
    });
  });

  // --- Confirmaciones de formularios (reemplaza onsubmit en línea, compatible con CSP) ---
  document.addEventListener("DOMContentLoaded", function () {
    document.querySelectorAll("form[data-confirm]").forEach(function (f) {
      f.addEventListener("submit", function (e) {
        if (!window.confirm(f.getAttribute("data-confirm"))) e.preventDefault();
      });
    });
  });

  // --- Anti doble-submit: desactiva el botón al enviar y muestra "Enviando…" ---
  // Delegado en document; corre DESPUÉS de la validación y de la confirmación,
  // así respeta un envío cancelado. El disable se DIFIERE (setTimeout 0) para
  // que el name/value del botón todavía viaje en el POST.
  document.addEventListener("submit", function (e) {
    if (e.defaultPrevented) return;                 // validación HTML5 o confirm cancelada
    var form = e.target;
    if (form.hasAttribute("data-ajax")) return;     // formularios AJAX (chat) se manejan solos
    var btn = form.querySelector('button[type="submit"], button:not([type]), input[type="submit"]');
    if (!btn || btn.disabled) return;
    setTimeout(function () {
      btn.disabled = true;
      if (btn.tagName === "BUTTON") { btn.dataset.orig = btn.innerHTML; btn.innerHTML = "Enviando…"; }
      else { btn.value = "Enviando…"; }
    }, 0);
  });

  // Si el usuario vuelve con "Atrás", el navegador puede restaurar la página
  // desde su caché con el botón todavía en "Enviando…" y desactivado.
  // Al mostrarse de nuevo la página, lo dejamos como estaba.
  window.addEventListener("pageshow", function (e) {
    if (!e.persisted) return;
    document.querySelectorAll("button:disabled[data-orig], input[type=submit]:disabled").forEach(function (b) {
      b.disabled = false;
      if (b.tagName === "BUTTON" && b.dataset.orig) { b.innerHTML = b.dataset.orig; delete b.dataset.orig; }
      else if (b.tagName === "INPUT" && b.value === "Enviando…") { b.value = b.defaultValue; }
    });
  });

})();
