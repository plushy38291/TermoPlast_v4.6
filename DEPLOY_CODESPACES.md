# TermoPlast — Despliegue público con GitHub Codespaces

Con esto conseguís el **despliegue web público 100% funcional** que pide la consigna,
gratis y sin tarjeta de crédito. Levanta todo el sistema (PHP + Python + MySQL) en la
nube de GitHub y te da una URL accesible desde cualquier navegador.

## Requisito
- Una cuenta de **GitHub** (gratis). Codespaces viene incluido (120 horas/mes sin tarjeta).

## Paso 1 — Crear el repositorio
1. Entrá a <https://github.com/new>.
2. Nombre: `termoplast` (o el que quieras). Dejalo **Private** (privado).
3. **Create repository**.

## Paso 2 — Subir el proyecto
> **IMPORTANTE:** el archivo `docker-compose.yml` y la carpeta `.devcontainer` tienen que
> quedar en la **raíz** del repositorio (no dentro de una subcarpeta), o el Codespace no
> arranca solo. Por eso subí **el contenido** de esta carpeta, no la carpeta en sí.

Opción A — por la web (más fácil):
1. En el repo vacío: **uploading an existing file**.
2. Arrastrá **todo lo que está adentro** de esta carpeta (incluidas las subcarpetas
   `config/`, `chatbot/`, `sql/`, `.devcontainer/`, etc.).
3. **Commit changes**.

Opción B — con Git desde tu PC (si lo tenés instalado), parada en esta carpeta:
```bash
git init && git add . && git commit -m "TermoPlast"
git branch -M main
git remote add origin https://github.com/TU_USUARIO/termoplast.git
git push -u origin main
```

## Paso 3 — Abrir el Codespace
1. En el repo: botón verde **Code → pestaña Codespaces → Create codespace on main**.
2. Esperá **1–2 minutos** la primera vez (baja las imágenes, compila y entrena el
   modelo del chatbot). Cuando termina, se abre solo el puerto **8080** con la app.

## Paso 4 — Hacer pública la URL
1. En la pestaña **PORTS** (abajo), buscá el puerto **8080**.
2. Click derecho → **Port Visibility → Public**.
3. Copiá la URL `https://....-8080.app.github.dev` — **esa es tu URL pública** para la defensa.

## Paso 5 — Fijar la clave del administrador (una vez)
La base ya trae un usuario `admin` (y un `operador` con clave conocida), así que
`crear_admin.php` no hace nada. Definí tus claves desde la terminal del Codespace:
```bash
docker compose exec web php tools/reset_admin.php                          # admin con clave aleatoria (la imprime)
docker compose exec web php tools/reset_admin.php operador TuClaveNueva123 # cambia la clave de operador
```

## Mapa (clave de CARTO)
CARTO ahora exige una API key gratuita para sus tiles. Pedila en <https://carto.com/basemaps/apikey>
(sin cuenta ni tarjeta), ponela en `.env` como `CARTO_KEY=...` y corré `docker compose up -d`.
Si la restringís por sitio en su panel, agregá tu dominio `*.app.github.dev`.

## Notas
- **Chatbot con IA en vivo (opcional):** editá el archivo `.env` y poné tu clave de Groq
  en `TERMOPLAST_LLM_KEY`, y en `chatbot/llm_config.json` poné `"backend": "openai"`.
  Sin clave, el chatbot funciona igual en modo extractivo (RAG).
- **Para la defensa:** entrá al Codespace y hacé el puerto público **antes** de empezar.
  El Codespace se frena a los ~30 min de inactividad; lo reanudás y sigue.
- La base se carga sola la primera vez con los `sql/`. Para resetearla:
  `docker compose down -v && docker compose up --build -d`.
