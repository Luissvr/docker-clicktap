#!/usr/bin/env bash
# Respaldo de ClickTap en el VPS: base de datos (pg_dump del esquema) y archivos subidos (logos y menús).
# Borra los respaldos con más de CLICKTAP_RETENCION_DIAS días (14 por defecto).
#
#   scripts/produccion/respaldar.sh [carpeta_destino]
#
# Programado en el cron del usuario que despliega (ver docs/DESPLIEGUE_VPS.md):
#   30 4 * * * /opt/clicktap/scripts/produccion/respaldar.sh >> /var/log/clicktap/respaldo.log 2>&1
set -euo pipefail
umask 077

RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$RAIZ"
ENV_FILE="${CLICKTAP_ENV_FILE:-.env.produccion}"
DESTINO="${1:-${CLICKTAP_RESPALDOS:-/var/backups/clicktap}}"
RETENCION="${CLICKTAP_RETENCION_DIAS:-14}"

dc() {
    docker compose -f docker-compose.produccion.yml --env-file "$ENV_FILE" "$@"
}

leer() {
    grep -E "^$1=" "$ENV_FILE" | tail -n 1 | cut -d= -f2- | tr -d '\r' | sed -E "s/^\"(.*)\"$/\1/; s/^'(.*)'$/\1/"
}

USUARIO="$(leer DB_USERNAME)"
BASE="$(leer DB_DATABASE)"
ESQUEMA="$(leer DB_SCHEMA)"
ESQUEMA="${ESQUEMA:-clicktap}"
FECHA="$(date +%Y%m%d-%H%M%S)"
BASE_ARCHIVO="$DESTINO/clicktap-db-$FECHA.dump"
ARCHIVOS="$DESTINO/clicktap-archivos-$FECHA.tar.gz"

mkdir -p "$DESTINO"
echo "$(date -Is) Respaldo de ClickTap en $DESTINO"

dc exec -T db pg_dump -U "$USUARIO" -d "$BASE" --schema "$ESQUEMA" --no-owner --no-privileges \
    --format custom --compress 6 > "$BASE_ARCHIVO.parcial"
dc exec -T db pg_restore --list < "$BASE_ARCHIVO.parcial" > /dev/null
mv "$BASE_ARCHIVO.parcial" "$BASE_ARCHIVO"

# La caché de logos de Supabase y las subidas temporales de Livewire se pueden regenerar.
# Ruta relativa al directorio de trabajo del contenedor (/var/www/html): Git Bash no la reescribe.
dc exec -T app tar -C storage/app \
    --exclude=private/logo-cache --exclude=private/livewire-tmp --exclude=livewire-tmp --exclude=.clicktap-check \
    -czf - . > "$ARCHIVOS.parcial"
gzip -t "$ARCHIVOS.parcial"
mv "$ARCHIVOS.parcial" "$ARCHIVOS"

find "$DESTINO" -maxdepth 1 -type f -name 'clicktap-*' -mtime +"$RETENCION" -delete
find "$DESTINO" -maxdepth 1 -type f -name 'clicktap-*.parcial' -mmin +60 -delete

echo "$(date -Is) Listo: $(du -h "$BASE_ARCHIVO" | cut -f1) de base y $(du -h "$ARCHIVOS" | cut -f1) de archivos; se conservan $RETENCION días."
