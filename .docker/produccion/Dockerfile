# Imágenes de producción de ClickTap. El código, las dependencias y los estilos quedan dentro de la imagen;
# los datos (base, archivos subidos, sesiones y registros) viven en volúmenes.
#
# Destinos:
#   app -> PHP-FPM, workers y programador (mismo código, distinto comando)
#   web -> nginx con los archivos públicos ya compilados
#
# Se construye desde la raíz del repositorio con docker-compose.produccion.yml.

ARG PHP_VERSION=8.3
# Misma versión de Node que los equipos de desarrollo. Los npm más nuevos rechazan el package-lock actual
# (le falta react, dependencia implícita de un paquete opcional de @laravel/multiplex que no se usa al compilar).
ARG NODE_VERSION=24.13.0

FROM php:${PHP_VERSION}-fpm-alpine AS php-base

# Mismas extensiones que la imagen de desarrollo, sin las cabeceras de compilación en la imagen final.
RUN set -eux; \
    apk add --no-cache freetype icu-libs libjpeg-turbo libpng libpq libzip; \
    apk add --no-cache --virtual .clicktap-build-deps freetype-dev icu-dev libjpeg-turbo-dev libpng-dev libzip-dev postgresql-dev; \
    docker-php-ext-configure gd --with-freetype --with-jpeg; \
    docker-php-ext-install -j"$(nproc)" bcmath exif gd intl opcache pdo_pgsql pgsql zip; \
    apk del --no-network .clicktap-build-deps; \
    php -m | grep -qx pdo_pgsql

FROM php-base AS vendor

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_NO_INTERACTION=1
WORKDIR /var/www/html

COPY src/composer.json src/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-progress

COPY src/ ./
RUN composer dump-autoload --no-dev --optimize --no-scripts

FROM node:${NODE_VERSION}-alpine AS assets

WORKDIR /app
COPY src/package.json src/package-lock.json src/.npmrc ./
RUN npm ci --no-audit --no-fund --ignore-scripts

COPY src/vite.config.js ./
COPY src/resources ./resources
COPY src/app/Filament ./app/Filament
COPY --from=vendor /var/www/html/vendor/filament ./vendor/filament
COPY --from=vendor /var/www/html/vendor/laravel/framework/src/Illuminate/Pagination/resources/views ./vendor/laravel/framework/src/Illuminate/Pagination/resources/views
RUN mkdir -p public storage/framework/views && npm run build

FROM php-base AS app

WORKDIR /var/www/html

COPY .docker/produccion/php.ini /usr/local/etc/php/conf.d/zz-clicktap.ini
COPY .docker/produccion/php-fpm.conf /usr/local/etc/php-fpm.d/zz-clicktap.conf
COPY .docker/produccion/entrypoint.sh /usr/local/bin/clicktap-entrypoint
COPY .docker/produccion/loop.sh /usr/local/bin/clicktap-loop

COPY src/ ./
COPY --from=vendor /var/www/html/vendor ./vendor
COPY --from=assets /app/public/build ./public/build

# El código queda de root y solo lectura para PHP; www-data escribe únicamente en storage y bootstrap/cache.
RUN set -eux; \
    sed -i 's/\r$//' /usr/local/bin/clicktap-entrypoint /usr/local/bin/clicktap-loop; \
    chmod 0755 /usr/local/bin/clicktap-entrypoint /usr/local/bin/clicktap-loop; \
    mkdir -p storage/app/public storage/app/private storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/framework/publications storage/logs bootstrap/cache; \
    ln -sfn ../storage/app/public public/storage; \
    php artisan package:discover --ansi; \
    chown root:root /var/www/html; \
    chmod 0755 /var/www/html; \
    chown -R www-data:www-data storage bootstrap/cache

USER www-data

ENTRYPOINT ["clicktap-entrypoint"]
CMD ["php-fpm"]

FROM nginx:stable-alpine AS web

COPY .docker/produccion/nginx.conf /etc/nginx/conf.d/default.conf
COPY src/public /var/www/html/public
COPY --from=assets /app/public/build /var/www/html/public/build

RUN set -eux; \
    sed -i 's/\r$//' /etc/nginx/conf.d/default.conf; \
    ln -sfn ../storage/app/public /var/www/html/public/storage; \
    nginx -t
