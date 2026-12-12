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

## Reglas de negocio
- No se fija una política de scripts (CSP `script-src`): Livewire y Alpine evalúan expresiones en línea.
- `TRUSTED_PROXIES='*'` solo es aceptable si el puerto del panel no está expuesto a internet.

## Limitaciones y pendientes
El VPS no está contratado: nada de este módulo se ha verificado en el servidor real.
