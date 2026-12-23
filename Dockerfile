# SimuWork production image (Sprint 7.1). One image runs the app (web + API over HTTPS), the queue worker
# and the scheduler. FrankenPHP (Caddy + PHP) serves the built web app, the offline 3D/desk views and the API,
# and issues HTTPS certificates for HQ and every provider subdomain on demand.
#
# PHP runs in classic mode (a fresh application per request, OPcache on). Octane worker mode keeps the app in
# memory between requests; it is not used until tenant-context reset is audited (isolation comes first).

# --- 1. Web app and offline embeds --------------------------------------------------------------------------
FROM node:22-bookworm-slim AS web
WORKDIR /src
COPY package.json package-lock.json ./
COPY packages ./packages
COPY web ./web
RUN npm ci --no-audit --no-fund && npm run build -w web

# --- 2. PHP dependencies ------------------------------------------------------------------------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY api/composer.json api/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY api ./
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev --no-scripts

# --- 3. Runtime ---------------------------------------------------------------------------------------------
FROM dunglas/frankenphp:1-php8.3-bookworm
# OB-8 (23 Dec 2026): phpredis pinned. The newest release stopped building ("Cannot find php_phpser_api.h"),
# which broke every image build; 6.2.0 is the last release that built here. Raise it deliberately, not by accident.
RUN install-php-extensions pdo_pgsql pgsql redis-6.2.0 intl zip gd bcmath opcache pcntl \
 && apt-get update && apt-get install -y --no-install-recommends postgresql-client curl libcap2-bin poppler-utils antiword catdoc tesseract-ocr tesseract-ocr-eng python3-zxing-cpp python3-pil ffmpeg \
    libreoffice-writer-nogui libreoffice-calc-nogui pdftk-java fonts-liberation fonts-dejavu-core \
 && rm -rf /var/lib/apt/lists/* \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY deploy/php.ini "$PHP_INI_DIR/conf.d/zz-simuwork.ini"
WORKDIR /app/api
COPY --from=vendor /app /app/api
COPY --from=web /src/web/dist /app/web
COPY deploy/Caddyfile /etc/simuwork/Caddyfile
ARG APP_VERSION=dev
ENV APP_VERSION=${APP_VERSION} XDG_DATA_HOME=/data XDG_CONFIG_HOME=/config
# Run as www-data; only the server binary may bind ports 80 and 443.
RUN rm -f .env && php artisan package:discover --ansi && php artisan storage:link && mkdir -p storage/app/public storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache /data /config \
 && chown -R www-data:www-data storage bootstrap/cache /data /config \
 && setcap cap_net_bind_service=+ep /usr/local/bin/frankenphp
USER www-data
EXPOSE 80 443
HEALTHCHECK --interval=15s --timeout=5s --start-period=30s CMD curl -fsS http://127.0.0.1:9180/up || exit 1
CMD ["frankenphp", "run", "--config", "/etc/simuwork/Caddyfile"]
