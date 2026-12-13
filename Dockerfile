# Stage 1: Build frontend assets
FROM node:20-alpine AS node-builder
WORKDIR /app
COPY package*.json ./
RUN npm ci
COPY . .
RUN npm run build

# Stage 2: Production Container
FROM dunglas/frankenphp:1-php8.4

# Install required PHP extensions (including MySQL drivers)
RUN install-php-extensions \
    pdo_mysql \
    mysqli \
    zip \
    gd \
    intl \
    bcmath \
    opcache

RUN apt-get update && apt-get install -y --no-install-recommends unzip git curl && \
    apt-get clean && rm -rf /var/lib/apt/lists/*

WORKDIR /app

# Copy application files
COPY . /app
COPY --from=node-builder /app/public/build /app/public/build

# Install Composer dependencies
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN composer install --no-interaction --optimize-autoloader --no-dev

# Fix Laravel permissions
RUN chown -R www-data:www-data /app/storage /app/bootstrap/cache

ENV PORT=80
EXPOSE 80

# Clean Caddyfile configured for HTTP on port 80
RUN echo ':80 {\n\
    root * /app/public\n\
    route {\n\
        php_server\n\
    }\n\
    file_server\n\
    log {\n\
        output stdout\n\
    }\n\
}' > /etc/caddy/Caddyfile

ENTRYPOINT ["/usr/local/bin/frankenphp"]
CMD ["run", "--config", "/etc/caddy/Caddyfile"]