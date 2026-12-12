# 15 — Producción y despliegue en VPS
Última revisión: 2026-12-11 · Estado: 🟡 (preparado, VPS aún no contratado)

## Objetivo
Dejar el panel listo para salir del PC del administrador a un VPS propio (Vultr, región Santiago) con su propia base PostgreSQL, sin Supabase, accesible solo a través de Cloudflare Tunnel.

## Actores
Administrador; socio que despliega; Cloudflare Tunnel (`cloudflared`); nginx; PHP-FPM.

## Requisitos
| ID | El sistema debe… | Estado | Verificación |
|---|---|---|---|
| DEP-01 | Aceptar los encabezados `X-Forwarded-*` (HTTPS e IP real) solo desde proxies de confianza: por defecto la propia máquina y las redes privadas de Docker, configurable con `TRUSTED_PROXIES`. | ✅ | ProductionHardeningTest: https_from_the_tunnel_reaches_the_theme_through_a_trusted_proxy, forwarded_https_from_an_untrusted_address_is_ignored |
| DEP-02 | Calcular la dirección del tema y de la fuente del panel al dibujar la página, para que detrás del túnel se carguen por HTTPS y no queden bloqueadas por contenido mixto. | ✅ | ProductionHardeningTest: https_from_the_tunnel_reaches_the_theme_through_a_trusted_proxy |
| DEP-03 | Enviar en todas las respuestas `X-Content-Type-Options`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy` y una CSP que impide incrustar el panel en sitios ajenos; HSTS solo en producción sobre HTTPS. | ✅ | ProductionHardeningTest: every_response_carries_the_security_headers, hsts_is_sent_only_in_production_over_https |
| DEP-04 | Redirigir la raíz `/` al panel; el servidor del panel no tiene portada pública y `/up` responde sin sesión para los chequeos de salud. | ✅ | ExampleTest; AdminUiTest: root_redirects_to_the_panel_without_a_public_frontend |
| DEP-05 | Funcionar con la base propia del servidor sin Supabase (CAT-12) y trasladar logos y menús al disco del servidor (LOG-11). | ✅ | OwnDatabaseModeTest; MediaMigrationFromSupabaseTest |
| DEP-06 | Comprobar con `clicktap:check-production` que el servidor está listo, sin mostrar secretos: entorno `production`, depuración apagada, `APP_KEY`, `APP_URL` con HTTPS, base PostgreSQL que responde y no apunta a Supabase, migraciones al día, cuentas activas, copia local apagada, disco de archivos con escritura y enlace `public/storage`, logos que sigan en Supabase, cookie segura, proxies, señal de los workers e integraciones de publicación. Falla si algo impide operar; avisa si solo degrada. | ✅ | ProductionReadinessCheckTest |
| DEP-07 | Construir una imagen de producción propia (`.docker/produccion/Dockerfile`): PHP 8.3-FPM con las mismas extensiones que desarrollo, dependencias sin las de desarrollo, recursos de Vite compilados dentro de la imagen y código de solo lectura (propiedad de root; solo `storage` y `bootstrap/cache` escribibles por `www-data`). nginx sirve los estáticos y `/storage`, y responde 404 a cualquier PHP que no sea `index.php`, 403 a archivos ocultos y entrega los SVG subidos con una CSP que impide ejecutar scripts. | 🟡 | Manual: ensayo local del 2026-12-11 (`/`, `/up`, `/.env`, `/storage/x.php`, `/vendor/autoload.php`, `/composer.json`). |
| DEP-08 | Levantarse con `docker-compose.produccion.yml` (PostgreSQL, app, worker de publicación, worker de investigación, programador, nginx y `cloudflared`) sin puertos públicos: nginx escucha solo en `127.0.0.1` y la entrada es Cloudflare Tunnel (perfil `tunel`). Base, `storage/app`, `storage/framework` y logs viven en volúmenes con nombre. | 🟡 | Manual: ensayo local del 2026-12-11. |
| DEP-09 | Usar PostgreSQL 17 (imagen Debian) con zona horaria UTC, intercalación `en_US.UTF-8` y el esquema `clicktap` en el `search_path`, igual que Supabase, para que los datos restaurados ordenen y fechen igual. | 🟡 | Manual: ensayo local del 2026-12-11. |
| DEP-10 | Volcar Supabase solo en lectura (`scripts/produccion/volcar-supabase.sh`, sin dueños ni permisos) y restaurarlo en la base del servidor (`restaurar-volcado.sh <volcado> --confirmar`): detiene la app, reemplaza el esquema, se detiene ante el primer error, muestra conteos y comprueba que no queden migraciones pendientes. | 🟡 | Manual: ensayo del 2026-12-11 (35 tablas, 132 páginas, sin migraciones pendientes). |
| DEP-11 | Detener los workers sin cortar un trabajo a medias: el bucle termina tras la iteración en curso al recibir la señal de parada, con un plazo de 2 min para el de publicación y 1 min para el de investigación. | 🟡 | Manual: ensayo del 2026-12-11 (ambos se detienen en 1 s con código 0). |
| DEP-12 | Respaldar la base (`pg_dump` verificado con `pg_restore --list`) y los archivos de `storage/app` (sin cachés) con `respaldar.sh`, con retención configurable (14 días por defecto) y sin que un respaldo a medias reemplace uno bueno; `descargar-respaldos.sh` trae los últimos al PC. | 🟡 | Manual: ensayo del 2026-12-11. |
| DEP-13 | Aprovisionar el VPS (Ubuntu 24.04) con `aprovisionar-vps.sh`: usuario con llave SSH, sin acceso de root ni por contraseña, firewall que solo admite SSH, fail2ban, actualizaciones automáticas, swap y Docker. Desplegar con `desplegar.sh`: respaldo previo, construcción, migraciones y `clicktap:check-production`. | 🟡 | — (requiere el VPS). |

## Reglas de negocio
- No se fija una política de scripts (CSP `script-src`): Livewire y Alpine evalúan expresiones en línea.
- `TRUSTED_PROXIES='*'` solo es aceptable si el puerto del panel no está expuesto a internet.

## Limitaciones y pendientes
- El VPS no está contratado: nada de este módulo se ha verificado en el servidor real. El ensayo del 2026-12-11 levantó el stack completo en Docker local con un volcado real de Supabase.
- La imagen fija Node 24.13.0 (npm 11.6): npm 11.21 o superior rechaza el `package-lock.json` actual. Regenerar el lock es un cambio de dependencias pendiente de aprobación.
- 8 páginas sin publicar perdieron su logo en Supabase y no tienen copia en ninguna parte: hay que volver a subirlo desde el editor (LOG-01 lo deja en el disco del servidor).
