#!/bin/sh
# Repite un comando de Artisan (por ejemplo clicktap:publication-worker --once) hasta que Docker
# pida detener el contenedor (TERM, o QUIT que hereda la imagen de PHP-FPM). La señal se atiende al
# terminar la pasada en curso, sin cortarla.
set -u

detener=0
trap 'detener=1' TERM INT QUIT

while [ "$detener" -eq 0 ]; do
    if ! php artisan "$@"; then
        echo "clicktap: 'php artisan $*' terminó con error; se reintenta." >&2
    fi
    if [ "$detener" -eq 0 ]; then
        sleep "${CLICKTAP_LOOP_PAUSE:-2}"
    fi
done
