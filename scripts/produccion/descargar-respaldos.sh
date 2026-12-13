#!/usr/bin/env bash
# Copia al PC el respaldo más reciente del VPS (base y archivos), para tener una copia fuera del servidor.
# Funciona en Git Bash de Windows (usa ssh y scp).
#
#   scripts/produccion/descargar-respaldos.sh usuario@ip-del-vps [carpeta_local]
set -euo pipefail
umask 077

SERVIDOR="${1:-}"
LOCAL="${2:-$HOME/ClickTap_Backups/vps}"
REMOTO="${CLICKTAP_RESPALDOS:-/var/backups/clicktap}"

if [ -z "$SERVIDOR" ]; then
    echo "Uso: $0 usuario@ip-del-vps [carpeta_local]" >&2
    exit 1
fi

LISTA="$(ssh "$SERVIDOR" "ls -1t $REMOTO/clicktap-db-*.dump $REMOTO/clicktap-archivos-*.tar.gz 2>/dev/null || true")"
ULTIMA_BASE="$(printf '%s\n' "$LISTA" | grep '/clicktap-db-' | head -n 1 || true)"
ULTIMOS_ARCHIVOS="$(printf '%s\n' "$LISTA" | grep '/clicktap-archivos-' | head -n 1 || true)"

if [ -z "$ULTIMA_BASE" ] || [ -z "$ULTIMOS_ARCHIVOS" ]; then
    echo "No hay respaldos completos en $SERVIDOR:$REMOTO." >&2
    exit 1
fi

mkdir -p "$LOCAL"
scp "$SERVIDOR:$ULTIMA_BASE" "$SERVIDOR:$ULTIMOS_ARCHIVOS" "$LOCAL/"
echo "Copiados en $LOCAL: $(basename "$ULTIMA_BASE") y $(basename "$ULTIMOS_ARCHIVOS")."
