// ============================================================
//  chatbot.js — Lógica del widget de chat del asistente.
//  Envía el mensaje al puente PHP y muestra la respuesta.
// ============================================================
(function () {
  document.addEventListener("DOMContentLoaded", function () {
    var toggle = document.getElementById("cb-toggle");
    var panel  = document.getElementById("cb-panel");
    var cerrar = document.getElementById("cb-cerrar");
    var form   = document.getElementById("cb-form");
    var input  = document.getElementById("cb-input");
    var body   = document.getElementById("cb-body");
    var csrf   = document.getElementById("cb-csrf");
    if (!toggle || !panel || !form) return;

    function abrir(v) {
      panel.classList.toggle("cb-open", v);
      toggle.setAttribute("aria-expanded", v ? "true" : "false");
      toggle.setAttribute("aria-label", v ? "Cerrar asistente" : "Abrir asistente");
      toggle.textContent = v ? "✕" : "💬";     // el botón flotante refleja el estado
      if (v) input.focus();
    }

    // ---- Memoria de la conversación ----
    // Se guarda en sessionStorage (solo esta pestaña; se borra al cerrarla o
    // al salir de la cuenta) para que el chat NO se reinicie cuando tocás un
    // link como "Ver mis diseños →" y cambiás de página.
    var CLAVE = "tp_chat_" + (body.getAttribute("data-uid") || "0");
    var MAX_MSGS = 60;
    function leer() {
      try { return JSON.parse(sessionStorage.getItem(CLAVE)) || { abierto: false, msgs: [] }; }
      catch (e) { return { abierto: false, msgs: [] }; }
    }
    var memoria = leer();
    function guardar() {
      try {
        memoria.msgs = memoria.msgs.slice(-MAX_MSGS);
        sessionStorage.setItem(CLAVE, JSON.stringify(memoria));
      } catch (e) { /* sin almacenamiento: el chat funciona igual, sin memoria */ }
    }
    // Al salir de la cuenta se borra la conversación.
    document.querySelectorAll('form[action$="logout.php"]').forEach(function (f) {
      f.addEventListener("submit", function () { try { sessionStorage.removeItem(CLAVE); } catch (e) {} });
    });

    // Arranca CERRADO, salvo que vengas de tocar un link del propio chat
    // (así seguís la charla en la página nueva).
    abrir(false);

    toggle.addEventListener("click", function () {
      var v = !panel.classList.contains("cb-open");
      abrir(v); memoria.abierto = v; guardar();
    });
    cerrar.addEventListener("click", function () { abrir(false); memoria.abierto = false; guardar(); });
    document.addEventListener("keydown", function (e) { if (e.key === "Escape" && panel.classList.contains("cb-open")) { abrir(false); memoria.abierto = false; guardar(); } });

    function burbuja(texto, quien, comoHTML) {
      var d = document.createElement("div");
      d.className = "cb-msg " + quien;
      if (comoHTML) d.innerHTML = texto; else d.textContent = texto;
      body.appendChild(d);
      body.scrollTop = body.scrollHeight;
      return d;
    }

    // Botones de acción del bot (label y url vienen de listas fijas del PHP).
    function ponerAcciones(burb, acciones) {
      var cont = document.createElement("div");
      cont.className = "cb-acciones";
      acciones.forEach(function (ac) {
        if (!ac || !ac.url || !ac.label) return;
        var a = document.createElement("a");
        a.className = "cb-accion";
        a.setAttribute("href", ac.url);
        a.textContent = ac.label + " →";
        // Si te vas por un link del chat, en la página nueva el chat se reabre.
        a.addEventListener("click", function () { memoria.abierto = true; guardar(); });
        cont.appendChild(a);
      });
      if (cont.childNodes.length) burb.appendChild(cont);
    }

    // Restaurar la conversación guardada.
    memoria.msgs.forEach(function (m) {
      if (m.q === "user") burbuja(m.t, "user", false);
      else {
        var b = burbuja(m.t, "bot", true);
        if (m.a && m.a.length) ponerAcciones(b, m.a);
      }
    });
    if (memoria.abierto && memoria.msgs.length) abrir(true);

    form.addEventListener("submit", function (e) {
      e.preventDefault();
      var msg = input.value.trim();
      if (!msg) return;
      burbuja(msg, "user", false);        // el texto del usuario NUNCA como HTML
      memoria.msgs.push({ q: "user", t: msg }); guardar();
      input.value = "";
      // Indicador "escribiendo…" (tres puntitos animados) mientras el asistente
      // responde. Útil sobre todo cuando genera con un LLM (tarda unos segundos).
      var esperando = burbuja('<span class="cb-typing" aria-label="escribiendo"><span></span><span></span><span></span></span>', "bot", true);

      var datos = new URLSearchParams();
      datos.append("mensaje", msg);
      datos.append("csrf", csrf ? csrf.value : "");

      var endpoint = form.getAttribute("data-endpoint") || "chatbot_responder.php";
      fetch(endpoint, {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: datos.toString(),
      })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          esperando.innerHTML = d.respuesta || "…";   // la respuesta del server puede traer <strong>
          // Acciones sugeridas: el bot no solo responde, te lleva a la acción
          // (navegar o pre-llenar un pedido). label y url los arma el PHP
          // (listas fijas), por eso usamos textContent/href y no innerHTML.
          var acciones = Array.isArray(d.acciones) && d.acciones.length
            ? d.acciones
            : (d.accion ? [d.accion] : []);
          acciones = acciones.filter(function (ac) { return ac && ac.url && ac.label; })
                             .map(function (ac) { return { url: String(ac.url), label: String(ac.label) }; });
          if (acciones.length) ponerAcciones(esperando, acciones);
          memoria.msgs.push({ q: "bot", t: d.respuesta || "…", a: acciones }); guardar();
          body.scrollTop = body.scrollHeight;
        })
        .catch(function () {
          esperando.textContent = "No pude conectarme. Reintentá en un momento.";
        });
    });
  });
})();
