#!/usr/bin/env bash
# Restaura un volcado del esquema de ClickTap (pg_dump formato custom) en la base del stack de producción.
# Detiene la app y los workers, BORRA el esquema actual y lo recrea desde el volcado.
#
#   scripts/produccion/restaurar-volcado.sh backups/supabase-clicktap-AAAAMMDD-HHMMSS.dump --confirmar
#
# Usa .env.produccion; para el ensayo local: CLICKTAP_ENV_FILE=.env.ensayo
set -euo pipefail

RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$RAIZ"
ENV_FILE="${CLICKTAP_ENV_FILE:-.env.produccion}"
ARCHIVO="${1:-}"

dc() {
    docker compose -f docker-compose.produccion.yml --env-file "$ENV_FILE" "$@"
}

leer() {
    grep -E "^$1=" "$ENV_FILE" | tail -n 1 | cut -d= -f2- | tr -d '\r' | sed -E "s/^\"(.*)\"$/\1/; s/^'(.*)'$/\1/"
}

if [ -z "$ARCHIVO" ] || [ ! -f "$ARCHIVO" ] || [ "${2:-}" != "--confirmar" ]; then
    echo "Uso: $0 <archivo.dump> --confirmar" >&2
    echo "Reemplaza el esquema de la base definida en $ENV_FILE por el contenido del volcado." >&2
    exit 1
fi
if [ ! -f "$ENV_FILE" ]; then
    echo "No existe $ENV_FILE" >&2
    exit 1
fi

HOST="$(leer DB_HOST)"
USUARIO="$(leer DB_USERNAME)"
BASE="$(leer DB_DATABASE)"
ESQUEMA="$(leer DB_SCHEMA)"
ESQUEMA="${ESQUEMA:-clicktap}"

if [ "$HOST" != "db" ]; then
    echo "DB_HOST de $ENV_FILE debe ser db (la base del stack), no $HOST." >&2
    exit 1
fi

echo "[1/4] Deteniendo la app y los workers para que nadie escriba durante la restauración..."
dc stop app web publication-worker research-worker scheduler >/dev/null 2>&1 || true
dc up -d --wait db

echo "[2/4] Reemplazando el esquema $ESQUEMA de la base $BASE..."
dc exec -T db psql -v ON_ERROR_STOP=1 -q -U "$USUARIO" -d "$BASE" -c "DROP SCHEMA IF EXISTS \"$ESQUEMA\" CASCADE;"
dc exec -T db pg_restore --no-owner --no-privileges --exit-on-error -U "$USUARIO" -d "$BASE" < "$ARCHIVO"
dc exec -T db psql -v ON_ERROR_STOP=1 -q -U "$USUARIO" -d "$BASE" -c "ANALYZE;"

echo "[3/4] Comprobando el contenido restaurado..."
dc exec -T db psql -v ON_ERROR_STOP=1 -U "$USUARIO" -d "$BASE" -At -F ' ' -c "
    select 'tablas', count(*) from information_schema.tables where table_schema = '$ESQUEMA'
    union all select 'disparadores', count(*) from information_schema.triggers where trigger_schema = '$ESQUEMA'
    union all select 'migraciones', count(*) from \"$ESQUEMA\".migrations
    union all select 'usuarios', count(*) from \"$ESQUEMA\".users
    union all select 'paginas', count(*) from \"$ESQUEMA\".paginas;"

echo "[4/4] Levantando el stack..."
dc up -d --wait
dc exec -T app php artisan migrate:status --pending --no-interaction || true

echo "Restauración terminada. Siguiente paso: php artisan clicktap:migrate-media-from-supabase (ver docs/DESPLIEGUE_VPS.md)."
