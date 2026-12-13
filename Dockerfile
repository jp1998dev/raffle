# Stage 1: Build frontend assets
FROM node:20-alpine AS node-builder
WORKDIR /app
COPY package*.json ./
RUN npm ci
COPY . .
RUN npm run build

# Stage 2: Production Container
FROM dunglas/frankenphp:1.1-php8.2

# Install zip extension with pre-compiled binary tool
ADD https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions /usr/local/bin/
RUN chmod +x /usr/local/bin/install-php-extensions && \
    install-php-extensions zip && \
    apt-get update && apt-get install -y --no-install-recommends unzip git && \
    apt-get clean && rm -rf /var/lib/apt/lists/*

WORKDIR /app

# Copy application files
COPY . /app
COPY --from=node-builder /app/public/build /app/public/build

# Install Composer dependencies
COPY --from=composer:2.7 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN composer install --no-interaction --optimize-autoloader --no-dev --ignore-platform-reqs

# Fix Laravel permissions
RUN chown -R www-data:www-data /app/storage /app/bootstrap/cache

# Environment variables
ENV PORT=80
ENV FRANKENPHP_CONFIG="listen :80"
EXPOSE 80

# CRITICAL: Overwrite the Caddyfile so Caddy does NOT force HTTPS or redirects!
RUN echo 'http://:80 {\n\
    root * /app/public\n\
    php_server\n\
    file_server\n\
    log {\n\
        output stdout\n\
    }\n\
}' > /etc/caddy/Caddyfile

ENTRYPOINT ["/usr/local/bin/frankenphp"]
CMD ["run", "--config", "/etc/caddy/Caddyfile"]