ARG PFARRPLANER_VERSION=dev
ARG PFARRPLANER_COMMIT=
ARG PFARRPLANER_RELEASE_DATE=
ARG PFARRPLANER_VERSION_SCHEME=calver
FROM debian:bookworm-slim AS base
ARG PFARRPLANER_VERSION
ARG PFARRPLANER_COMMIT
ARG PFARRPLANER_RELEASE_DATE
ARG PFARRPLANER_VERSION_SCHEME
ENV PFARRPLANER_VERSION=${PFARRPLANER_VERSION} PFARRPLANER_COMMIT=${PFARRPLANER_COMMIT} PFARRPLANER_RELEASE_DATE=${PFARRPLANER_RELEASE_DATE} PFARRPLANER_VERSION_SCHEME=${PFARRPLANER_VERSION_SCHEME}
ENV DEBIAN_FRONTEND=noninteractive
RUN apt-get update && apt-get install -y --no-install-recommends ca-certificates curl gnupg lsb-release git unzip mariadb-client \
 && curl -sSLo /etc/apt/trusted.gpg.d/php.gpg https://packages.sury.org/php/apt.gpg \
 && echo "deb https://packages.sury.org/php/ $(lsb_release -sc) main" > /etc/apt/sources.list.d/php.list \
 && apt-get update && apt-get install -y --no-install-recommends php8.4-cli php8.4-fpm php8.4-mbstring php8.4-gd php8.4-intl php8.4-zip php8.4-xml php8.4-curl php8.4-mysql php8.4-sqlite3 php8.4-yaml php8.4-posix locales tzdata chromium chromium-driver \
 && curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
 && apt-get install -y --no-install-recommends nodejs \
 && sed -i 's|^listen = .*|listen = 9000|' /etc/php/8.4/fpm/pool.d/www.conf \
 && sed -i -E 's|^[[:space:];]*clear_env[[:space:]]*=.*$|clear_env = no|' /etc/php/8.4/fpm/pool.d/www.conf \
 && sed -i -E 's|^[[:space:];]*catch_workers_output[[:space:]]*=.*$|catch_workers_output = yes|' /etc/php/8.4/fpm/pool.d/www.conf \
 && mkdir -p /var/www/.config /var/www/.cache \
 && chown -R www-data:www-data /var/www \
 && echo 'de_DE.UTF-8 UTF-8' > /etc/locale.gen && locale-gen \
 && curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer \
 && rm -rf /var/lib/apt/lists/*
# Upload-Grenzen an die dokumentierte maximale Anhanggröße anpassen; die
# Standardwerte der Distribution (2 MiB/8 MiB) brechen direkte Uploads ab.
RUN printf '%s\n' \
  'upload_max_filesize = 100M' \
  'post_max_size = 110M' \
  'memory_limit = 256M' \
  > /etc/php/8.4/fpm/conf.d/99-pfarrplaner-uploads.ini \
  && cp /etc/php/8.4/fpm/conf.d/99-pfarrplaner-uploads.ini /etc/php/8.4/cli/conf.d/99-pfarrplaner-uploads.ini
ENV LANG=de_DE.UTF-8 LANGUAGE=de_DE:de LC_ALL=de_DE.UTF-8 TZ=Europe/Berlin
WORKDIR /var/www/html
COPY src/ /var/www/html/
RUN PUPPETEER_SKIP_DOWNLOAD=1 PLAYWRIGHT_SKIP_BROWSER_DOWNLOAD=1 npm install \
 && rm -f public/hot \
 && mkdir -p storage/logs storage/framework/cache storage/framework/sessions storage/framework/views bootstrap/cache \
 && chmod -R u+rwX,g+rwX,o-rwx storage bootstrap/cache
RUN printf '%s\n' \
  '#!/bin/sh' \
  'set -eu' \
  'mkdir -p /var/www/html/vendor' \
  'vendor_source="${PFARRPLANER_VENDOR_SOURCE:-/opt/pfarrplaner-vendor}"' \
  'composer_lock_hash="$(sha256sum /var/www/html/composer.lock | awk '\''{print $1}'\'')"' \
  '( flock 9' \
  '  if [ ! -f /var/www/html/vendor/autoload.php ] && [ -d "$vendor_source" ]; then' \
  '    cp -a "$vendor_source"/. /var/www/html/vendor/' \
  '  fi' \
  '  installed_lock_hash=""' \
  '  if [ -f /var/www/html/vendor/.composer-lock.sha256 ]; then' \
  '    installed_lock_hash="$(cat /var/www/html/vendor/.composer-lock.sha256)"' \
  '  fi' \
  '  if [ "$installed_lock_hash" != "$composer_lock_hash" ]; then' \
  '    if [ "${PFARRPLANER_COMPOSER_NO_DEV:-0}" = "1" ]; then' \
  '      composer install --no-interaction --prefer-dist --no-scripts --no-progress --no-dev' \
  '    else' \
  '      composer install --no-interaction --prefer-dist --no-scripts --no-progress' \
  '    fi' \
  '    printf '\''%s\\n'\'' "$composer_lock_hash" > /var/www/html/vendor/.composer-lock.sha256' \
  '  fi' \
  ') 9>/var/www/html/vendor/.composer-sync.lock' \
  'mkdir -p /var/www/html/storage/logs /var/www/html/storage/framework/cache /var/www/html/storage/framework/sessions /var/www/html/storage/framework/views /var/www/html/bootstrap/cache /var/backups/pfarrplaner' \
  'chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache /var/backups/pfarrplaner' \
  'chmod -R u+rwX,g+rwX,o-rwx /var/www/html/storage /var/www/html/bootstrap/cache /var/backups/pfarrplaner' \
  'touch /var/www/html/storage/logs/query.log' \
  'chmod 660 /var/www/html/storage/logs/query.log' \
  '(cd /var/www/html && php artisan config:clear >/dev/null 2>&1 || true)' \
  '(cd /var/www/html && php artisan permission:cache-reset >/dev/null 2>&1)' \
  'exec "$@"' \
  > /usr/local/bin/pfarrplaner-app-entrypoint \
 && chmod +x /usr/local/bin/pfarrplaner-app-entrypoint

# Entwicklungsabhängigkeiten bleiben ausschließlich in diesem und dem
# Entwicklungsimage; das Produktionsimage wird aus `base` separat aufgebaut.
FROM base AS development-vendor
RUN composer install --no-interaction --prefer-dist --no-scripts \
 && cp -a vendor /opt/pfarrplaner-vendor

FROM base AS development
COPY --from=development-vendor /var/www/html/vendor /var/www/html/vendor
COPY --from=development-vendor /opt/pfarrplaner-vendor /opt/pfarrplaner-vendor
ENV PFARRPLANER_VENDOR_SOURCE=/opt/pfarrplaner-vendor PFARRPLANER_COMPOSER_NO_DEV=0
RUN apt-get update && apt-get install -y --no-install-recommends php8.4-pcov qpdf \
 && rm -rf /var/lib/apt/lists/* \
 && printf '#!/bin/sh\nexec php-fpm8.4 -t\n' > /usr/local/bin/php-fpm-healthcheck \
 && chmod +x /usr/local/bin/php-fpm-healthcheck
CMD ["php-fpm8.4", "-F"]

FROM node:22-bookworm-slim AS node-runtime

FROM base AS production
ENV PFARRPLANER_VENDOR_SOURCE=/opt/pfarrplaner-vendor-production PFARRPLANER_COMPOSER_NO_DEV=1
COPY --from=node-runtime /usr/local/bin/node /usr/local/bin/node
RUN composer install --no-interaction --prefer-dist --no-scripts --no-dev \
 && composer dump-autoload --optimize --no-dev \
 && composer_lock_hash="$(sha256sum composer.lock | awk '{print $1}')" \
 && printf '%s\n' "$composer_lock_hash" > vendor/.composer-lock.sha256 \
 && apt-get update && apt-get upgrade -y \
 && apt-get install -y --no-install-recommends php8.4-swoole \
 && rm -rf /var/lib/apt/lists/*
RUN npm run build \
 && PUPPETEER_SKIP_DOWNLOAD=1 PLAYWRIGHT_SKIP_BROWSER_DOWNLOAD=1 npm prune --omit=dev \
 && apt-get purge -y nodejs \
 && apt-get autoremove -y --purge \
 && rm -rf /root/.npm \
 && rm -rf /var/lib/apt/lists/*
RUN printf '#!/bin/sh\nexec php-fpm8.4 -t\n' > /usr/local/bin/php-fpm-healthcheck && chmod +x /usr/local/bin/php-fpm-healthcheck
CMD ["php-fpm8.4", "-F"]

FROM node:22-bookworm-slim AS node
WORKDIR /app
RUN apt-get update \
 && apt-get install -y --no-install-recommends procps \
 && rm -rf /var/lib/apt/lists/*
COPY src/package*.json /app/
RUN PUPPETEER_SKIP_DOWNLOAD=1 PLAYWRIGHT_SKIP_BROWSER_DOWNLOAD=1 npm ci \
 && cp -a node_modules /opt/pfarrplaner-node-modules
RUN printf '%s\n' \
  '#!/bin/sh' \
  'set -eu' \
  'rm -f /app/public/hot' \
  'if [ ! -x /app/node_modules/.bin/vite ]; then' \
  '  mkdir -p /app/node_modules' \
  '  cp -a /opt/pfarrplaner-node-modules/. /app/node_modules/' \
  'fi' \
  'exec "$@"' \
  > /usr/local/bin/pfarrplaner-vite-entrypoint \
 && chmod +x /usr/local/bin/pfarrplaner-vite-entrypoint
