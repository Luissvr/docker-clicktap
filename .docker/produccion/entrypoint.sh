#!/bin/sh
# Prepara un contenedor de ClickTap (PHP-FPM, worker o programador) antes de ejecutar su comando.
# CLICKTAP_ROLE=app compila todas las cachés; los workers solo la configuración y los eventos.
set -eu

cd /var/www/html

mkdir -p \
    storage/app/public \
    storage/app/private \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/framework/publications \
    storage/logs

if [ -z "${APP_KEY:-}" ]; then
    echo "clicktap: falta APP_KEY en el archivo de entorno." >&2
    exit 1
fi

intentos=0
until php -r 'exit(@fsockopen(getenv("DB_HOST") ?: "db", (int) (getenv("DB_PORT") ?: 5432), $codigo, $mensaje, 2) ? 0 : 1);'; do
    intentos=$((intentos + 1))
    if [ "$intentos" -ge 30 ]; then
        echo "clicktap: la base de datos no responde en ${DB_HOST:-db}:${DB_PORT:-5432}." >&2
        exit 1
    fi
    sleep 2
done

if [ "${CLICKTAP_ROLE:-app}" = "app" ]; then
    php artisan optimize --no-interaction
else
    php artisan config:cache --no-interaction
    php artisan event:cache --no-interaction
fi

exec "$@"
