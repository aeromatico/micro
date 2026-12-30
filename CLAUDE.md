# micro.clouds.com.bo — plataforma SaaS multitenant (Aero.*)

> **Marca:** el producto es **Market** y su base es `market.com.bo`; todo lo demás (subdominios, tenants, temas) lo controla el multisite de esta app. No usar "micro", `micro.clouds.com.bo` ni `panel.market.com.bo` en nada de cara al público. `panel.market.com.bo` y `market.com.bo` funcionan ambos (mismo app); no migrar `APP_URL`. Directorio y repo `aeromatico/micro` son nombres técnicos.

OctoberCMS 4 / Laravel 12 / PHP 8.4 / MySQL / Redis / Tailwind 3 + Alpine.js (Pines). Dev server = fuente de verdad: aquí se genera y se hace `git push origin main` (repo `aeromatico/micro`); producción hace pull. Nunca `git pull`.

## Mapa
- `plugins/aero/*` — 44 plugins, cada uno un módulo del SaaS. `aero/sites` es el núcleo (Tenant, planes, roles, grants). Los demás son independientes o se acoplan de forma blanda (`class_exists()` + eventos `aero.*`).
- `themes/demo` (plataforma), `themes/microsites` (sitios de tenants), `themes/master`, `themes/whatsapp`.
- `.claude/skills/aero-plugin` — **empezar aquí para crear o extender un plugin** (scaffold + gotchas + verificación).
- `.claude/agents/` — `git-agent` (cron cada 10 min, commits por área), `docs-sync` (docs/guías con `claude -p`, manual), `docs-agent`.
- Memoria persistente: `~/.claude/projects/-www-wwwroot-micro-clouds-com-bo/memory/` (estado de cada plugin, incidentes).

## Comandos
```bash
PHP=/www/server/php/84/bin/php          # SIEMPRE este; el `php` del PATH es otra versión
sudo -u www $PHP artisan <cmd>          # artisan como `www`, NO como root (ver abajo)
$PHP artisan october:migrate            # único modo de aplicar migraciones
rm -f storage/cms/manifest.php          # si un plugin nuevo no muestra su menú
cd themes/<tema> && npm run build       # Tailwind; luego subir ?v= del asset (Cloudflare cachea 1 año)
```

## Herramientas del repo
- `bin/verify-plugin <plugin>` — compuerta de calidad de un plugin (lint, version.yaml, vistas, filtros, permisos/grants, tenant, tests). Correrla antes de dar por terminado un plugin.
- `bin/verify-all [--no-tests]` — corre verify-plugin y los tests de TODOS los plugins y resume (el estado de salud de la plataforma).
- `bin/aero-test <plugin> [filtro]` — tests aislados (SQLite en memoria, como `www`). Nunca `phpunit` pelado: ver `.claude/skills/aero-plugin`.
- `.claude/hooks/aero-check.sh` — hook PostToolUse (php -l y verify en cada edición); se activa con `.claude/settings.json`.

## Docs, guías y páginas de servicio
`docs-cli` (en el PATH) elige qué generar con Claude; nada es automático, todo queda en borrador.
- `docs-cli servicio <id> --si` — completa UN servicio (página de venta + docs + guías). Sin `--si` solo muestra qué falta.
- `docs-cli offer show|apply|revert <id>` — revisar/aplicar/deshacer la propuesta de página.
- `docs-cli list` / `docs-cli generate <id…>` — backlog general (`guide:…`, `doc:…`, `bootstrap:…`, `service:…`).

## Prohibido (ya costó datos o días)
- **NUNCA** `plugin:refresh` ni `plugin:rollback`/`rollbackPlugin()`: ignoran la versión y ejecutan el `down()` de casi todo (13 tablas de Sites perdidas el 2026-09-21). Para cambiar esquema: nueva versión en `version.yaml` + `october:migrate`.
- No correr artisan/tinker que escriba en `storage/` como root: deja archivos `root:root` y PHP-FPM (`www`) responde 500. Si pasa: `chown -R www:www storage/`.
- No poner secretos en `SettingsModel` (sin cifrado) ni en el repo.
- **Sin worktrees ni ramas por tarea**: trabajar y commitear directo sobre `main` en este checkout (una sesión en worktree no puede mergear ni migrar y obliga a interrumpir al usuario). El respaldo a GitHub lo hace el cron de root `bin/git-backup-push` cada 15 min (log en `.git/git-agent/backup-push.log`).
- No tocar la rama con `reset`/`rebase`: otras sesiones de Claude escriben en el mismo repo. Verificar con `git log` antes de asumir que un commit propio sigue ahí.

## Operación (decisiones 2026-10)
- **Retención de logs: 30 días.** `aero.sites:purge-event-logs` (registro de eventos del sistema) y `aero.sites:purge-logs` (conectores, chatbots, entregas de notify) corren a diario. Antes `system_event_logs` llegó a 2,9 GB.
- **Fallar cerrado**: sin tenant resuelto, un no-superadmin no ve nada (`scopeQueryToTenant` y las copias por plugin). `bin/verify-plugin` da error si un controller visible a `tenant_admin` no filtra por tenant.
- Cobros: `QrCode::markPaid()` es atómico (lock); solo quien lo gana dispara los eventos de pago. No marcar `status='paid'` por otra vía.
- Purgar un tenant borra sus filas en todas las tablas `aero_*` con `tenant_id` (`TenantDataPurger`), salvo el libro `aero_credits_*`.
- Llamadas HTTP externas: siempre `->connectTimeout(5)->timeout(25)`. Jobs: `$tries` y `$timeout` explícitos. Tareas frecuentes: `withoutOverlapping()`.
- **masterads está desactivado** (`plugin:disable`, tablas intactas) hasta que se rehaga. No reactivar sin pedirlo.

## Reglas de código October (fallan en silencio si se ignoran)
- Subcarpetas de plugin **siempre en minúsculas** (`classes/`, `models/`, `controllers/`, `jobs/`).
- `version.yaml`: cada versión = lista YAML `[línea de changelog, archivo.php, ...]`; un string plano no corre migraciones.
  Esa línea es pública (bitácora en /dev): una sola idea por versión, sin nombres internos de proveedores; si es una corrección empieza con «Corrige…», «Arregla…», «Evita…» o incluye «ya no…» (así se clasifica como Corrección; una mejora a algo existente usa «ahora…»/«antes…»).
- Permisos: `$user->hasAccess()`, nunca `hasPermission()` (ignora superadmin).
- Pantalla para tenants ⇒ además `registerPermissions` + menú, una migración `grant_*_to_tenant_admin.php` en `aero/sites/updates` (con `class_exists`). Sin ella el tenant ve "denegado".
- Datos de tenant: columna `tenant_id`; resolver con `Aero\Sites\Traits\ResolvesCurrentTenant`; los controllers filtran por tenant y **fallan cerrado**.
- Controller con lista/formulario ⇒ existen `index.php`/`create.php`/`update.php`, si no la página sale en blanco.
- Jobs: trait `Dispatchable`. Carbon 3: `diffInDays($f, true)` si quieres valor absoluto.
- Más detalle: `.claude/skills/aero-plugin/references/gotchas.md`.

## Convenciones
- Idioma de UI, docs y commits: español. Commits Conventional Commits (el git-agent los hace; si commiteas a mano, mismo estilo).
- Nuevos eventos: `aero.{plugin}.{algoOcurrido}`. Integraciones entre plugins: nunca `use` duro fuera de un guard `class_exists()`.
- Antes de crear un plugin, comprobar si la función cabe en uno existente (`ls plugins/aero`).
- Terminar una tarea = **verificado**: migración corrida, ruta/pantalla probada con un usuario del rol correcto, no solo "el código existe".

## Memoria y continuidad
- Índice: `~/.claude/projects/-www-wwwroot-micro-clouds-com-bo/memory/MEMORY.md` (se carga solo; ≤120 líneas; verificar con `bin/memory-lint`). Gotchas de código van en `.claude/skills/aero-plugin/references/gotchas.md`, no en memoria.
- Un `project_{plugin}_plugin.md` = **estado actual** (versión, qué hay, trampas, pendiente), ≤5 KB. Al cerrar una fase se **sobrescribe**; el historial es `git log`. Resuelto/obsoleto → `memory/archive/`.
- Hooks `session-handoff.sh`: al iniciar/compactar inyectan `.claude/HANDOFF.md` (notas escritas por ti) + foto automática del repo. Antes de cerrar o si el contexto va largo, sobrescribe `.claude/HANDOFF.md` con: qué se hacía, qué sigue, trampas. Verifica con `git log` antes de confiar.

## Skills útiles
`/aero-plugin` · `/docs-plugin` · `/form-guide` · `/service-offer` · `/pines` · `/october-*` (piezas sueltas: crud, model, api, job, event, mail…).

## Videos IA (viral)
Para crear o corregir videos desde una sesión: `bin/viral-video`, guía en `plugins/aero/viral/docs/cli.md`. CLI y pantalla deben ir a la par.
Mia ayuda en cada formulario de viral: un generador nuevo necesita su manual en `plugins/aero/viral/mia/` (ver `plugins/aero/viral/docs/mia.md`).
