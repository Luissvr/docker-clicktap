#!/usr/bin/env bash
# Publica una versión nueva de ClickTap en el VPS: respalda, trae el código, construye las imágenes,
# aplica las migraciones y reinicia los servicios. La primera instalación sigue docs/DESPLIEGUE_VPS.md.
#
#   scripts/produccion/desplegar.sh [rama_o_etiqueta]    (por defecto main)
set -euo pipefail

RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$RAIZ"
ENV_FILE="${CLICKTAP_ENV_FILE:-.env.produccion}"
REFERENCIA="${1:-main}"

dc() {
    docker compose -f docker-compose.produccion.yml --env-file "$ENV_FILE" "$@"
}

if [ ! -f "$ENV_FILE" ]; then
    echo "No existe $ENV_FILE" >&2
    exit 1
fi
if ! git diff --quiet || ! git diff --cached --quiet; then
    echo "Hay cambios sin versionar en el servidor; revísalos antes de desplegar (git status)." >&2
    exit 1
fi

echo "[1/5] Respaldo previo..."
if dc ps --status running --services | grep -qx db; then
    scripts/produccion/respaldar.sh
else
    echo "  La base no está en marcha: se omite (primera instalación)."
fi

echo "[2/5] Código ($REFERENCIA)..."
git fetch --tags --prune origin
if git rev-parse --verify --quiet "origin/$REFERENCIA^{commit}" >/dev/null; then
    git checkout --detach "origin/$REFERENCIA"
else
    git checkout --detach "$REFERENCIA"
fi
git log -1 --format='  %h %s (%ci)'

echo "[3/5] Construyendo las imágenes..."
dc build --pull

echo "[4/5] Migraciones..."
dc up -d --wait db
dc run --rm --no-deps app php artisan migrate --force --no-interaction

echo "[5/5] Reiniciando los servicios..."
dc up -d --wait --remove-orphans
dc exec -T app php artisan clicktap:check-production || true
docker image prune -f >/dev/null

echo "Despliegue terminado."
