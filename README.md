# ♻️ TermoPlast

**Tapitas recicladas convertidas en productos con diseño propio.**

TermoPlast es una plataforma para emprendedores que quieren fabricar piezas
(llaveros, portavasos, macetas) con plástico reciclado de tapitas. El
emprendedor sube su diseño, hace el pedido y sigue la fabricación paso a paso.
Al final ve cuánto plástico recuperó y cuánto CO₂ evitó.

---

## Qué se puede hacer

**Para el emprendedor**
- Subir un diseño propio y verlo en 2D y en 3D antes de pedirlo.
- Hacer pedidos y seguir cada etapa: registrado, en calentamiento, moldeado y finalizado.
- Retirar el pedido mostrando un **código QR**. El taller lo escanea y registra la entrega.
- Ver su **impacto**: kilos de plástico, tapitas recuperadas y CO₂ evitado.
- Descargar un **certificado de impacto** en PDF, que cualquiera puede verificar.
- Recibir **avisos** cuando su pedido cambia de estado.
- Probar el **simulador** de la prensa.
- Hablar con un **asistente** que responde dudas y consulta sus pedidos.

**Para el taller**
- Aprobar o rechazar diseños.
- Mover los pedidos por un **tablero de producción** y registrar las entregas.
- Ver un panel con indicadores y gráficos, y exportar listados.
- Gestionar materiales, puntos de retiro, emprendedores y usuarios.
- Cargarle documentos al asistente (**Conocimiento IA**) para que también responda con esa información.

**En la página de inicio**
- Calculadora pública: cuántas tapitas hacen falta para cada pieza.

---

## Probarlo en GitHub Codespaces

1. En este repositorio: **Code → Codespaces → Create codespace on main**.
2. Cuando abra la terminal:
   ```
   docker compose up -d
   ```
   Al minuto quedan funcionando la web, la base de datos y el asistente.
3. En la pestaña **Puertos** abrí el **8080**. Para entrar desde otro celular con el QR,
   ponelo en **Public**.

La primera vez, entrá a `/admin/crear_admin.php` para crear el usuario `admin`.
La contraseña se muestra una sola vez.

Más detalle en [DEPLOY_CODESPACES.md](DEPLOY_CODESPACES.md).

---

## Herramientas

PHP · MySQL / MariaDB · Python (asistente) · JavaScript · Docker · GitHub Codespaces

---

## Equipo

Gerónimo Porcel · Tatiana Shabb · Aldana Ybalo · Demian Valle

E.E.S.T. N.° 3 «Roberto Arlt» — Tortuguitas
