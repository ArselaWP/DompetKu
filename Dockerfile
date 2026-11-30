
# =========================
# PHP EXTENSIONS
# =========================
FROM php:8.3-cli AS php-ext

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libonig-dev \
        libzip-dev \
        libsqlite3-dev \
    && docker-php-ext-install pdo_mysql pdo_sqlite mbstring zip \
    && apt-get purge -y libonig-dev libzip-dev libsqlite3-dev \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html


# =========================
# BUILD BASE
# =========================
FROM php-ext AS base

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html


# =========================
# VENDOR STAGE
# Production dependencies
# =========================
FROM base AS vendor

COPY . .

RUN mkdir -p bootstrap/cache \
    storage/framework/cache \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    && composer install \
        --no-dev \
        --no-interaction \
        --prefer-dist \
        --no-progress \
        --optimize-autoloader


# =========================
# TEST STAGE
# Run automated tests
# =========================
FROM base AS test

COPY . .

COPY --from=vendor /var/www/html/vendor ./vendor

RUN cp .env.example .env \
    && mkdir -p bootstrap/cache storage/logs \
    && composer install \
        --no-interaction \
        --prefer-dist \
        --no-progress \
    && php artisan key:generate --force \
    && php artisan test --log-junit=storage/logs/junit.xml


# =========================
# PRODUCTION STAGE
# Runtime without dev dependencies
# =========================
FROM php-ext AS production

COPY . .

COPY --from=vendor /var/www/html/vendor ./vendor

# Copy entrypoint script
COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh

RUN mkdir -p \
        storage/framework/cache \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && php artisan package:discover --ansi \
    && chmod -R 775 storage bootstrap/cache \
    && chmod +x /usr/local/bin/docker-entrypoint.sh

EXPOSE 8000

ENTRYPOINT ["/bin/sh", "/usr/local/bin/docker-entrypoint.sh"]

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
