// ============================================================
//  password_fuerza.js
//  Para cada <input class="pw-fuerza"> muestra debajo:
//   · la LISTA de requisitos mínimos, que se van tildando (✓) a
//     medida que el usuario los cumple, y
//   · una barra de seguridad (débil → fuerte).
//  Si en el mismo formulario hay un campo para repetir la contraseña
//  (otro input con autocomplete="new-password"), agrega el requisito
//  "Las dos contraseñas coinciden".
//  Mientras falte algún requisito, el navegador no deja enviar el
//  formulario. Los requisitos son los MISMOS que valida el servidor
//  (requisitos_password() en includes/seguridad.php).
// ============================================================
(function () {
  var REQUISITOS = [
    { id: "largo", txt: "Al menos 8 caracteres",            ok: function (p) { return p.length >= 8; } },
    { id: "may",   txt: "Una letra mayúscula (A-Z)",        ok: function (p) { return /\p{Lu}/u.test(p); } },
    { id: "min",   txt: "Una letra minúscula (a-z)",        ok: function (p) { return /\p{Ll}/u.test(p); } },
    { id: "num",   txt: "Un número (0-9)",                  ok: function (p) { return /\p{N}/u.test(p); } },
    { id: "sim",   txt: "Un símbolo (por ej. ! @ # $ . -)", ok: function (p) { return /[^\p{L}\p{N}]/u.test(p); } }
  ];

  function puntuar(p) {
    var s = 0;
    REQUISITOS.forEach(function (r) { if (r.ok(p)) s++; });
    if (p.length >= 12) s++;
    return s;                                   // 0..6
  }
  var NIVELES = [
    { txt: "Muy débil", col: "#dc2626", w: "15%" },
    { txt: "Muy débil", col: "#dc2626", w: "20%" },
    { txt: "Débil",     col: "#f59e0b", w: "40%" },
    { txt: "Débil",     col: "#f59e0b", w: "50%" },
    { txt: "Aceptable", col: "#eab308", w: "65%" },
    { txt: "Buena",     col: "#65a30d", w: "85%" },
    { txt: "Fuerte",    col: "#15803d", w: "100%" }
  ];

  function crearItem(lista, txt) {
    var li = document.createElement("li");
    li.className = "pw-req";
    li.innerHTML = '<span class="pw-ico" aria-hidden="true"></span><span class="pw-txt"></span>';
    li.querySelector(".pw-txt").textContent = txt;
    lista.appendChild(li);
    return li;
  }

  function init() {
    document.querySelectorAll("input.pw-fuerza").forEach(function (inp) {
      var form = inp.form;
      var repetir = null;
      if (form) {
        form.querySelectorAll('input[type="password"][autocomplete="new-password"]').forEach(function (o) {
          if (o !== inp && !repetir) repetir = o;
        });
      }

      var cont = document.createElement("div");
      cont.className = "pw-box";
      cont.innerHTML =
        '<p class="pw-titulo">Tu contraseña tiene que tener:</p>' +
        '<ul class="pw-reqs" aria-live="polite"></ul>' +
        '<div class="pw-track"><div class="pw-bar"></div></div>' +
        '<small class="pw-nivel"></small>';
      var lista = cont.querySelector(".pw-reqs");
      var bar = cont.querySelector(".pw-bar");
      var lbl = cont.querySelector(".pw-nivel");

      var items = REQUISITOS.map(function (r) { return { r: r, li: crearItem(lista, r.txt) }; });
      var liCoincide = repetir ? crearItem(lista, "Las dos contraseñas coinciden") : null;

      // Si el campo tiene el "ojito" (tema.js lo envuelve en .pw-wrap), la lista va debajo del envoltorio.
      (inp.closest(".pw-wrap") || inp).insertAdjacentElement("afterend", cont);

      function actualizar() {
        var p = inp.value, faltan = [];
        items.forEach(function (it) {
          var ok = it.r.ok(p);
          it.li.classList.toggle("ok", ok);
          if (!ok) faltan.push(it.r.txt.toLowerCase());
        });
        if (liCoincide) {
          var coincide = p !== "" && repetir.value === p;
          liCoincide.classList.toggle("ok", coincide);
          repetir.setCustomValidity(repetir.value && !coincide ? "Las contraseñas no coinciden." : "");
        }
        inp.setCustomValidity(p && faltan.length ? "Falta: " + faltan.join(", ") + "." : "");
        if (!p) { bar.style.width = "0"; lbl.textContent = ""; return; }
        var n = NIVELES[puntuar(p)];
        bar.style.width = n.w; bar.style.background = n.col;
        lbl.textContent = "Seguridad: " + n.txt;
      }
      inp.addEventListener("input", actualizar);
      if (repetir) repetir.addEventListener("input", actualizar);
      actualizar();
    });
  }
  if (document.readyState !== "loading") init();
  else document.addEventListener("DOMContentLoaded", init);
})();
