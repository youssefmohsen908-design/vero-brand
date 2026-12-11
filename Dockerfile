# syntax=docker/dockerfile:1.7
#
# Vero store - production image.
#   target "app"  : PHP-FPM (also used for the queue worker and the scheduler)
#   target "web"  : Nginx serving static files and proxying PHP to the app container
# Build:  docker build --target app -t vero-app .   |   docker build --target web -t vero-web .

# ---------- 1. Frontend assets (Vite) ----------
# Same layout as the repository: frontend/ builds into ../backend/public/build
FROM node:22-alpine@sha256:2dcba0c1231f6aeb65339ab6c76a46f4c1e5f697de5a48243abdcbf50edbc498 AS assets
WORKDIR /build/frontend
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci
COPY frontend/vite.config.js ./
COPY frontend/resources ./resources
COPY backend/resources/views /build/backend/resources/views
RUN mkdir -p /build/backend/public && npm run build

# ---------- 2. PHP dependencies (no dev packages) ----------
FROM php:8.3.37-cli-alpine@sha256:c3d0127b2eca76fbbab1ea15f4832b4981a22826f5cccfe0cdc350a4fea02118 AS vendor
COPY --from=composer:2@sha256:faffbcaa22e8687143d4d26d474105f78a9ab13cd2835e3292b52d2768d75e50 /usr/bin/composer /usr/bin/composer
COPY --from=ghcr.io/mlocati/php-extension-installer:2.13.4@sha256:584fcc217b94a10187367552f6571cd8680ee4bf22bd752f1087a7d55e35e7de /usr/bin/install-php-extensions /usr/local/bin/
RUN apk add --no-cache unzip git && install-php-extensions dom mbstring simplexml
WORKDIR /app
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY backend/app ./app
COPY backend/bootstrap ./bootstrap
COPY backend/config ./config
COPY database ./database
COPY backend/routes ./routes
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative --no-scripts

# ---------- 3. Nginx (static files + reverse proxy to PHP-FPM) ----------
FROM nginx:1.28-alpine@sha256:a8b39bd9cf0f83869a2162827a0caf6137ddf759d50a171451b335cecc87d236 AS web
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY docker/fastcgi-vero.conf /etc/nginx/vero-fastcgi.conf
COPY docker/rate-limit-allowlist.conf /etc/nginx/vero-allowlist.conf
COPY backend/public /var/www/html/public
COPY --from=assets /build/backend/public/build /var/www/html/public/build
# Uploaded product/banner images live in a volume shared with the app container.
RUN rm -rf /var/www/html/public/storage && ln -s /var/www/html/storage/app/public /var/www/html/public/storage
HEALTHCHECK --interval=15s --timeout=3s --retries=5 CMD wget -qO- http://127.0.0.1/internal/ready >/dev/null || exit 1

# ---------- 4. Application (PHP-FPM) - default target ----------
FROM php:8.3.37-fpm-alpine@sha256:549babadcc4a570e04a84c3741723277968ee5430a38b9e8bf09616aea09e6da AS app
COPY --from=ghcr.io/mlocati/php-extension-installer:2.13.4@sha256:584fcc217b94a10187367552f6571cd8680ee4bf22bd752f1087a7d55e35e7de /usr/bin/install-php-extensions /usr/local/bin/
RUN apk add --no-cache tini su-exec curl fcgi \
 && install-php-extensions pdo_pgsql intl bcmath opcache pcntl gd exif zip redis

WORKDIR /var/www/html
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-vero.ini
COPY docker/fpm-pool.conf /usr/local/etc/php-fpm.d/zz-vero.conf
COPY docker/entrypoint.sh /usr/local/bin/vero-entrypoint
COPY docker/fpm-ready.sh /usr/local/bin/vero-fpm-ready

# The Laravel app (backend/) becomes the web root of the image; database/ is copied from the repository root.
COPY backend/ .
COPY database ./database
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /build/backend/public/build ./public/build

RUN chmod +x /usr/local/bin/vero-entrypoint /usr/local/bin/vero-fpm-ready \
 && rm -rf node_modules .env tests \
 && mkdir -p storage/app/public storage/app/private/receipts storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= php artisan package:discover --ansi \
 && chown -R www-data:www-data storage bootstrap/cache

HEALTHCHECK --interval=15s --timeout=5s --start-period=90s --retries=10 CMD /usr/local/bin/vero-fpm-ready
ENTRYPOINT ["/sbin/tini", "--", "vero-entrypoint"]
CMD ["php-fpm"]
