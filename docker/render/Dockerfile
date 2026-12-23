FROM php:8.4-fpm-alpine

# Install runtime dependencies, Nginx, and PHP extensions required by Laravel 13 + Filament v5 + PostgreSQL
RUN apk add --no-cache \
    nginx \
    gettext \
    curl \
    icu-dev \
    libpng-dev \
    libzip-dev \
    zip \
    unzip \
    postgresql-dev \
    && apk add --no-cache --virtual .build-deps \
    linux-headers \
    $PHPIZE_DEPS \
    && docker-php-ext-install -j$(nproc) pdo pdo_pgsql bcmath intl pcntl sockets gd zip opcache \
    && apk del .build-deps

# Production OPcache settings
ENV OPCACHE_VALIDATE_TIMESTAMPS=0 \
    OPCACHE_REVALIDATE_FREQ=0 \
    PORT=10000

# Copy PHP, OPcache, and PHP-FPM pool configurations
COPY docker/php/php.ini $PHP_INI_DIR/conf.d/99-pos.ini
COPY docker/php/opcache.ini $PHP_INI_DIR/conf.d/opcache.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/zz-pos.conf

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/backend

# Install PHP dependencies first for better layer caching
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-interaction --no-scripts

# Copy application source
COPY backend/ ./

# Discover packages and publish Filament v5 assets
RUN composer dump-autoload --optimize --no-dev \
    && php artisan package:discover --ansi \
    && php artisan filament:assets \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache /run/nginx \
    && chown -R www-data:www-data storage bootstrap/cache

# Copy Render Nginx template and startup script (strip CRLF in case repo was checked out on Windows)
COPY docker/render/nginx.conf.template /etc/nginx/http.d/default.conf.template
COPY docker/render/start.sh /usr/local/bin/start.sh
RUN sed -i 's/\r$//' /usr/local/bin/start.sh /etc/nginx/http.d/default.conf.template \
    && chmod +x /usr/local/bin/start.sh

EXPOSE 10000

CMD ["/usr/local/bin/start.sh"]
