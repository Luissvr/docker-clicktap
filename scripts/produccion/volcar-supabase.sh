#!/usr/bin/env bash
# Vuelca el esquema de ClickTap desde Supabase a un archivo pg_dump (formato custom). Solo lee.
# Toma la conexión de src/.env (o del archivo indicado) sin mostrar la contraseña.
#
#   scripts/produccion/volcar-supabase.sh [archivo_env] [carpeta_destino]
#
# Requiere Docker: usa el cliente pg_dump 17 de la imagen postgres:17 (Supabase corre PostgreSQL 17).
set -euo pipefail
umask 077

RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
ENV_ORIGEN="${1:-$RAIZ/src/.env}"
DESTINO="${2:-$RAIZ/backups}"

leer() {
    grep -E "^$1=" "$ENV_ORIGEN" | tail -n 1 | cut -d= -f2- | tr -d '\r' | sed -E "s/^\"(.*)\"$/\1/; s/^'(.*)'$/\1/"
}

if [ ! -f "$ENV_ORIGEN" ]; then
    echo "No existe $ENV_ORIGEN" >&2
    exit 1
fi

HOST="$(leer DB_HOST)"
PUERTO="$(leer DB_PORT)"
BASE="$(leer DB_DATABASE)"
USUARIO="$(leer DB_USERNAME)"
ESQUEMA="$(leer DB_SCHEMA)"
PUERTO="${PUERTO:-5432}"
ESQUEMA="${ESQUEMA:-clicktap}"

case "$HOST" in
    *supabase*) ;;
    *)
        echo "DB_HOST de $ENV_ORIGEN no apunta a Supabase ($HOST)." >&2
        exit 1
        ;;
esac

mkdir -p "$DESTINO"
ARCHIVO="$DESTINO/supabase-$ESQUEMA-$(date +%Y%m%d-%H%M%S).dump"

echo "Volcando el esquema $ESQUEMA de $HOST (solo lectura)..."
PGPASSWORD="$(leer DB_PASSWORD)" docker run --rm -e PGPASSWORD -e PGSSLMODE=require postgres:17 \
    pg_dump --host "$HOST" --port "$PUERTO" --username "$USUARIO" --dbname "$BASE" \
        --schema "$ESQUEMA" --no-owner --no-privileges --format custom --compress 6 > "$ARCHIVO.parcial"
mv "$ARCHIVO.parcial" "$ARCHIVO"

TABLAS="$(docker run --rm -i postgres:17 pg_restore --list < "$ARCHIVO" | grep -c " TABLE $ESQUEMA " || true)"
echo "Listo: $ARCHIVO ($(du -h "$ARCHIVO" | cut -f1), $TABLAS tablas)."
