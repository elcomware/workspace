# Laptop-only production-mode review. The OCI release uses reviewed image digests.
FROM node:24-bookworm-slim AS node
FROM composer:2 AS composer
FROM php:8.4-fpm-bookworm AS build
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx \
    && apt-get update \
    && apt-get install -y --no-install-recommends git unzip openssl libpq-dev libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j2 pdo_pgsql bcmath intl zip gd pcntl opcache \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /app
# Profile-only repairs do not invalidate locked dependencies or frontend builds.
COPY --exclude=deploy/local-review --exclude=.agent . .
# The launcher supplies only git archive output, not a working tree or its secrets.
RUN test ! -e .env && test ! -e auth.json && test ! -e public/hot \
    && test ! -e bootstrap/cache/config.php \
    && sha256sum composer.lock package-lock.json > /tmp/locks.sha256 \
    && APP_ENV=testing APP_DEBUG=false DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=array SESSION_DRIVER=array MAIL_MAILER=array QUEUE_CONNECTION=sync COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader \
    && composer check-platform-reqs --no-dev \
    && npm ci --no-audit --no-fund \
    && APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=array SESSION_DRIVER=array MAIL_MAILER=array QUEUE_CONNECTION=sync npm run build:ssr \
    && npm ci --omit=dev --no-audit --no-fund \
    && sha256sum -c /tmp/locks.sha256 \
    && php deploy/production/content-review/stage-release-assets.php \
    && php deploy/production/content-review/check-slot-inventory.php \
    && test -s public/build/manifest.json && test -s bootstrap/ssr/app.js \
    && test ! -e .env && test ! -e public/hot

FROM build AS runtime
ARG SOURCE_SHA
LABEL org.opencontainers.image.revision=$SOURCE_SHA
RUN rm -rf docs tests .agent .github \
    && chmod -R a+rX /app \
    && mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache /run/workspace-fpm \
    && chown -R 10001:10001 storage bootstrap/cache /run/workspace-fpm \
    && chmod 0750 storage/app/private /run/workspace-fpm \
    && chmod 0755 storage/app/public \
    && ln -s ../storage/app/public public/storage
COPY deploy/local-review /app/deploy/local-review
# COPY --chmod also applies to newly created parents; config directories need traversal.
RUN install -d -m 0755 /etc/workspace \
    && for module in /app/Modules/*; do install -d -m 0755 "$module/resources/views"; done
COPY --chmod=644 deploy/production/container/php-fpm.conf /etc/workspace/php-fpm.conf
COPY --chmod=644 deploy/local-review/php.ini /usr/local/etc/php/conf.d/99-workspace-review.ini
COPY --chmod=755 deploy/local-review/runtime-entry /usr/local/bin/review-runtime
USER 10001:10001
RUN for file in /app/artisan /app/vendor/autoload.php /app/public/index.php /etc/workspace/php-fpm.conf; do \
        test -r "$file" || { echo "Not readable by runtime UID: $file" >&2; ls -ld "$(dirname "$file")"; exit 1; }; \
    done
ENTRYPOINT ["/usr/local/bin/review-runtime"]
CMD ["php-fpm", "-F", "-y", "/etc/workspace/php-fpm.conf"]

FROM nginx:1.28-alpine AS edge
RUN apk add --no-cache curl && install -d -m 0755 /etc/workspace
ARG SOURCE_SHA
LABEL org.opencontainers.image.revision=$SOURCE_SHA
COPY --from=runtime /app/public /app/public
COPY --chmod=644 deploy/local-review/nginx.conf /etc/workspace/nginx.conf
USER 10002:10002
RUN test -r /etc/workspace/nginx.conf && test -r /app/public/index.php && test -r /app/public/build/manifest.json
ENTRYPOINT ["nginx","-c","/etc/workspace/nginx.conf","-g","daemon off;"]
