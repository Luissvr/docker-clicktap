# 13 — Operación y procesos en segundo plano
Última revisión: 2026-12-12 · Estado: ✅

## Objetivo
Dejar documentado cómo se levanta el sistema y qué procesos y comandos lo sostienen.

## Requisitos
| ID | El sistema debe… | Estado | Verificación |
|---|---|---|---|
| OPE-01 | Levantarse con **dos archivos de Compose** (`docker-compose.yml` + `docker-compose.supabase.yml`); con solo el primero el contenedor `app` pierde Supabase y el login deja de funcionar. | ✅ | Manual (incidente del 2026-11-09, sin pérdida de datos). |
| OPE-02 | Mantener cuatro procesos en segundo plano: planificador (poda diaria 03:15), `publication-worker`, `sync-worker` y `research-worker`, junto a los servicios `app`, `db` y `web` (`127.0.0.1:8080`). | ✅ | Manual. |
| OPE-03 | Ofrecer los comandos `export-public`, `create-partner`, `research-route`, `create-route-pages`, `research-website`, `cache-supabase-logos`, `migrate-logos-to-supabase`, `sync-local-catalog`, `prune-page-trash`, `prepare-shared-database`, `migrate-media-from-supabase` y `check-production`. | ✅ | Parcial: ver pruebas de cada módulo. |
| OPE-04 | Respaldar y restaurar la base con `scripts/backup` y `scripts/restore` (`.ps1`/`.sh`) y preparar la publicación con `prepare-publish.ps1`. | 🟡 | Manual. |
| OPE-05 | Ejecutar las pruebas aisladas sin parámetros extra: cuentas y contenido en SQLite en memoria (o solo `clicktap_test` del PostgreSQL local), Supabase, GitHub, Cloudflare y la investigación sin destino real, peticiones HTTP sin simular rechazadas y configuración en caché rechazada. | ✅ | TestIsolationTest |
| OPE-08 | Revertir las migraciones sin errores en SQLite y PostgreSQL: los índices se eliminan antes que su columna. | ✅ | StockPurchasesTest (revierte las migraciones tras cada prueba) |
| OPE-06 | No ofrecer frontend público en el servidor del panel: `/` redirige a `/admin` sin cargar sus recursos (DEP-04). | ✅ | AdminUiTest: root_redirects_to_the_panel_without_a_public_frontend |
| OPE-09 | Reutilizar la conexión a Supabase entre peticiones cuando `DB_PERSISTENT=true` (apagado por defecto). | 🟡 | Manual (medición del 2026-12-12). |
| OPE-07 | Ejecutar integración continua automática. | ❌ | Ver PEN-12. |

## Reglas de negocio
- Los archivos `src/.env.supabase` y `src/.env.local-respaldo` contienen secretos y **no se versionan**.
- Las rutas web son `/` (redirige a `/admin`), `/up` (chequeo de salud), `/preview/{slug}` (autenticada) y `/media/page-logo/{pagina}/{version}`.

## Limitaciones y pendientes
Hoy todo corre en el PC del administrador y no hay CI (PEN-12). El paso a un VPS con acceso remoto por Cloudflare Tunnel está preparado en el módulo 15.
