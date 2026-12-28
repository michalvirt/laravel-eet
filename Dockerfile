FROM node:24-bookworm-slim AS assets
WORKDIR /app
COPY package*.json .npmrc ./
RUN npm ci --no-audit --no-fund
COPY tsconfig.json vite.config.js ./
COPY resources ./resources
RUN npm run build

# From PHP 8.6 on the official image comes without mbstring.
FROM php:8.6-fpm-trixie

RUN apt-get update && apt-get install -y --no-install-recommends \
        nginx supervisor openssl libonig-dev libxml2-dev libpng-dev libzip-dev unzip git \
    && docker-php-ext-install mbstring pdo_mysql pcntl bcmath gd soap zip \
    && rm -rf /var/lib/apt/lists/*

# The image ships no php.ini. Accounting exports of several months need more than 128 MB.
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf 'memory_limit=256M\nexpose_php=Off\n' > "$PHP_INI_DIR/conf.d/app.ini"

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
COPY . .
COPY --from=assets /app/public/build public/build
RUN mkdir -p bootstrap/cache storage/app/private storage/framework/cache/data \
        storage/framework/sessions storage/framework/views storage/logs \
    && composer install --no-dev --optimize-autoloader --no-interaction \
    && chown -R www-data:www-data storage bootstrap/cache

COPY docker/nginx.conf /etc/nginx/sites-available/default
COPY docker/supervisord.conf /etc/supervisor/conf.d/app.conf
COPY docker/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

EXPOSE 8080
ENTRYPOINT ["/entrypoint.sh"]
CMD ["supervisord", "-n", "-c", "/etc/supervisor/conf.d/app.conf"]
