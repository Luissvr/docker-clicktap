# Despliegue de ClickTap en el VPS

Guía para sacar el panel del PC a un VPS propio con su propia base PostgreSQL, sin Supabase. Los requisitos y su estado están en [requisitos/15-produccion-y-despliegue.md](requisitos/15-produccion-y-despliegue.md).

## 1. Cómo queda montado

```
Internet ──► Cloudflare (HTTPS) ──► túnel ──► cloudflared ──► nginx (web:80) ──► PHP-FPM (app:9000)
                                                                  │
                                       PostgreSQL 17 (db) ◄───────┴──► worker de publicación
                                                                       worker de investigación
                                                                       programador (schedule:work)
```

- Todo corre con `docker-compose.produccion.yml`. El VPS no abre puertos web: nginx escucha solo en `127.0.0.1:8080` y la entrada pública es Cloudflare Tunnel. El cortafuegos solo admite SSH.
- Los datos viven en volúmenes de Docker: `postgres_data` (base), `storage_app` (logos y menús), `storage_framework` (sesiones, caché, colas de publicación) y `storage_logs`.
- La configuración y los secretos van en `/opt/clicktap/.env.produccion` (plantilla: `.env.produccion.example`). Ese archivo no se versiona.
- Las páginas públicas siguen en Cloudflare Pages: el worker de publicación sube los cambios al repositorio de GitHub como hasta ahora.

## 2. Crear el VPS en Vultr

1. **Cloud Compute**, región **Santiago**, imagen **Ubuntu 24.04 LTS x64**.
2. Tamaño recomendado: **2 vCPU y 4 GB de RAM** (con 2 GB funciona, pero queda justo con PHP, PostgreSQL y los workers).
3. Agrega tu clave SSH pública en la creación para entrar como root la primera vez.
4. Activa **Auto Backups** de Vultr: es una copia de todo el servidor, aparte de los respaldos diarios de la sección 7.
5. Opcional: un grupo de firewall de Vultr que solo permita SSH (puerto 22).

## 3. Preparar el servidor (una sola vez)

Desde el PC, en Git Bash:

```bash
scp scripts/produccion/aprovisionar-vps.sh root@IP_DEL_VPS:/root/
ssh root@IP_DEL_VPS 'bash /root/aprovisionar-vps.sh clicktap "ssh-ed25519 AAAA... tu-clave-publica"'
```

El script crea el usuario `clicktap` (solo entra con clave SSH), bloquea el acceso de root y por contraseña, deja SSH como único puerto abierto, activa fail2ban, las actualizaciones de seguridad automáticas y 2 GB de swap, e instala Docker.

**Antes de cerrar la sesión de root**, comprueba en otra terminal que entras con `ssh clicktap@IP_DEL_VPS`.

## 4. Traer el código

En el VPS, como `clicktap`:

```bash
ssh-keygen -t ed25519 -f ~/.ssh/github_clicktap -N "" -C "vps-clicktap"
cat ~/.ssh/github_clicktap.pub
```

Agrega esa clave en GitHub, en el repositorio `docker-clicktap` → Settings → Deploy keys, **solo lectura**. Después:

```bash
cat >> ~/.ssh/config <<'EOF'
Host github.com
  IdentityFile ~/.ssh/github_clicktap
  IdentitiesOnly yes
EOF
git clone git@github.com:<cuenta>/docker-clicktap.git /opt/clicktap
cd /opt/clicktap
```

Atajo útil para el resto de la guía (agrégalo a `~/.bashrc`):

```bash
alias ct='docker compose -f /opt/clicktap/docker-compose.produccion.yml --env-file /opt/clicktap/.env.produccion'
```

## 5. Configurar `.env.produccion`

```bash
cp .env.produccion.example .env.produccion
chmod 600 .env.produccion
nano .env.produccion
```

| Variable | Valor |
|---|---|
| `APP_KEY` | **La misma** que `src/.env` del PC. Si cambia, los datos cifrados y las sesiones dejan de valer. |
| `APP_URL` | La dirección pública del panel, por ejemplo `https://panel.clicktap.app`. |
| `DB_PASSWORD` | Nueva y aleatoria: `openssl rand -hex 32`. |
| `GITHUB_API_TOKEN`, `CLOUDFLARE_*`, `OPENROUTER_API_KEY`, `BRAVE_SEARCH_API_KEY` | Los mismos valores que usa hoy el PC. |
| `CLOUDFLARE_TUNNEL_TOKEN` | El token del túnel (sección 6). |
| `SUPABASE_S3_*` | Solo para el día del cambio, para copiar logos y menús. Se borran al terminar. |

## 6. Cloudflare Tunnel

1. En Cloudflare Zero Trust → Networks → Tunnels → **Create a tunnel** (tipo Cloudflared), por ejemplo `clicktap-panel`.
2. Copia el token que aparece en el comando de instalación y pégalo en `CLOUDFLARE_TUNNEL_TOKEN`. No instales cloudflared en el sistema: ya viene en el stack (perfil `tunel`).
3. En **Public Hostname** agrega el subdominio del panel (el de `APP_URL`) con servicio **HTTP** y URL **`web:80`**.
4. Recomendado: una aplicación de **Cloudflare Access** para ese subdominio con una política por correo para el equipo. Agrega una capa antes del inicio de sesión del panel.

## 7. Día del cambio

Mientras dura el cambio nadie debe editar en el panel del PC: lo que se cambie en Supabase después del volcado se pierde.

1. **PC (Git Bash):** detén el panel local y vuelca Supabase. El volcado solo lee:
   ```bash
   docker compose -f docker-compose.yml -f docker-compose.supabase.yml stop
   scripts/produccion/volcar-supabase.sh
   ```
   Queda en `backups/supabase-clicktap-AAAAMMDD-HHMMSS.dump`.
2. **PC:** súbelo al VPS:
   ```bash
   ssh clicktap@IP_DEL_VPS 'mkdir -p /opt/clicktap/backups'
   scp backups/supabase-clicktap-AAAAMMDD-HHMMSS.dump clicktap@IP_DEL_VPS:/opt/clicktap/backups/
   ```
3. **VPS:** construye las imágenes y restaura la base. El script detiene la app, reemplaza el esquema, muestra los conteos y comprueba que no queden migraciones pendientes:
   ```bash
   cd /opt/clicktap
   ct build --pull
   scripts/produccion/restaurar-volcado.sh backups/supabase-clicktap-AAAAMMDD-HHMMSS.dump --confirmar
   ```
4. **VPS:** copia logos y menús de Supabase Storage al disco del servidor. Primero simula y revisa el informe; los marcados «Por recuperar de la publicación» se traen desde GitHub:
   ```bash
   ct exec app php artisan clicktap:migrate-media-from-supabase
   ct exec app php artisan clicktap:migrate-media-from-supabase --apply
   ```
   En el ensayo quedaron 8 logos sin origen (páginas sin publicar): hay que volver a subirlos desde el editor.
5. **VPS:** borra las líneas `SUPABASE_S3_*` de `.env.produccion` y recrea los servicios:
   ```bash
   ct up -d --wait
   ```
6. **VPS:** comprueba que todo esté listo. No debe aparecer ninguna «Falla»:
   ```bash
   ct exec app php artisan clicktap:check-production
   ```
7. Entra al panel por su dirección pública con tu cuenta de siempre. Abre una página, revisa que se vean su logo y su menú, y **publica una página de prueba** para confirmar GitHub y Cloudflare.
8. Programa el respaldo diario (sección 8) y ejecútalo una vez a mano.

Si algo sale mal antes del paso 7, sigue usando el PC: Supabase no se modificó.

## 8. Respaldos

En el VPS, `crontab -e`:

```
30 4 * * * /opt/clicktap/scripts/produccion/respaldar.sh >> /var/log/clicktap/respaldo.log 2>&1
```

Cada respaldo deja en `/var/backups/clicktap` la base (`clicktap-db-FECHA.dump`, verificado) y los archivos (`clicktap-archivos-FECHA.tar.gz`). Se conservan 14 días (`CLICKTAP_RETENCION_DIAS`).

Para tener una copia fuera del servidor, desde el PC (por ejemplo, una vez por semana):

```bash
scripts/produccion/descargar-respaldos.sh clicktap@IP_DEL_VPS
```

**Restaurar** en un servidor nuevo: prepara el VPS (secciones 3 a 6), construye las imágenes y luego:

```bash
scripts/produccion/restaurar-volcado.sh /ruta/clicktap-db-FECHA.dump --confirmar
gunzip -c /ruta/clicktap-archivos-FECHA.tar.gz | ct exec -T app tar -C storage/app -xf -
```

## 9. Operación diaria

| Tarea | Comando (en `/opt/clicktap`) |
|---|---|
| Publicar una versión nueva | `scripts/produccion/desplegar.sh` (rama `main`; respalda, construye, migra y verifica) |
| Estado de los servicios | `ct ps` |
| Registros | `ct logs -f --tail=100 app publication-worker` |
| Registro de Laravel | `ct exec app sh -c 'tail -f storage/logs/laravel-*.log'` |
| Reiniciar un worker | `ct restart publication-worker` |
| Crear una cuenta | `ct exec app php artisan clicktap:create-partner correo@dominio --name="Nombre"` |
| Verificar el servidor | `ct exec app php artisan clicktap:check-production` |

`desplegar.sh` se niega a correr si hay cambios sin versionar en el servidor: el código del VPS solo cambia por Git.

## 10. Después del cambio

- Deja de usar Supabase desde el PC: el entorno de desarrollo debe trabajar contra su PostgreSQL local, sin `docker-compose.supabase.yml`.
- Pausa el proyecto de Supabase cuando el VPS lleve unos días estable. No lo borres hasta tener varios respaldos del VPS descargados.
- El código de sincronización con Supabase sigue en el repositorio hasta confirmar que no se necesita.
