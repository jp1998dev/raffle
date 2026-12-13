# Stage 1: Build frontend assets with Node
FROM node:20-alpine AS node-builder
WORKDIR /app
COPY package*.json ./
RUN npm ci
COPY . .
RUN npm run build

# Stage 2: Final Production FrankenPHP Container
FROM dunglas/frankenphp:1.1-php8.2

# Install ONLY zip & unzip via pre-compiled helper (zero compilation, takes 2 seconds)
ADD https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions /usr/local/bin/
RUN chmod +x /usr/local/bin/install-php-extensions && \
    install-php-extensions zip && \
    apt-get update && apt-get install -y --no-install-recommends unzip git && \
    apt-get clean && rm -rf /var/lib/apt/lists/*

WORKDIR /app

# Copy application files
COPY . /app

# Copy compiled frontend assets from Node stage
COPY --from=node-builder /app/public/build /app/public/build

# Install Composer dependencies (optimised)
COPY --from=composer:2.7 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN composer install --no-interaction --optimize-autoloader --no-dev --ignore-platform-reqs

# Fix Laravel storage and cache permissions
RUN chown -R www-data:www-data /app/storage /app/bootstrap/cache

# Environment & ports
ENV PORT=80
EXPOSE 80

CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]git add Dockerfile