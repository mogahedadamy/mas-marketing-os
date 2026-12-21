# Local foundation / integration image; not a production web server.
FROM node:22-bookworm-slim AS assets
WORKDIR /app
COPY . .
RUN if [ -f package-lock.json ]; then npm ci --no-audit --no-fund; else npm install --no-audit --no-fund; fi
RUN npm run build

FROM php:8.4-cli-bookworm AS app
WORKDIR /app
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libonig-dev libzip-dev libxml2-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql mbstring pcntl zip \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY . .
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && composer install --no-interaction --prefer-dist --no-dev --optimize-autoloader
COPY --from=assets /app/public/build /app/public/build
CMD ["php","artisan","serve","--host=0.0.0.0","--port=8000"]
